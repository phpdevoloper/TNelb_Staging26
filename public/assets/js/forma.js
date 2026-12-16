$(document).ready(function () {

    var cfg = window.COMPETENCY_FORM_CONFIG || {};


    // --------------------------------------------------
    // COMMON FUNCTION: UPDATE EXISTING DOCUMENT LINK
    // --------------------------------------------------
    function updateDocumentLink($container, fileUrl) {

        if (!$container || !$container.length || !fileUrl) {
            return;
        }

        let $fileLink;

        // Use the container itself for age proof and file-link containers
        if (
            $container.hasClass("file-link") ||
            $container.hasClass("age-file-link")
        ) {
            $fileLink = $container;
        } else {
            $fileLink = $container.find(".file-link").first();
        }

        // Create container if it does not exist
        if (!$fileLink.length) {
            $fileLink = $('<div class="file-link mt-2"></div>');
            $container.append($fileLink);
        }

        // Replace all existing content with only the latest document link
        $fileLink
            .removeClass("d-none")
            .html(`
            <a href="${fileUrl}"
               target="_blank"
               rel="noopener noreferrer"
               class="text-primary fw-bold">

                <i class="fa fa-file-pdf-o text-danger"></i>
                View Document

            </a>
        `)
            .show();
    }

    // --------------------------------------------------
    // DOCUMENT UPLOAD CLICK
    // --------------------------------------------------

    $(document).on("click", ".upload-btn", function () {

        let btn = $(this);
        let row = btn.closest(".row");

        // --------------------------------------------------
        // DOCUMENT CATEGORY
        // --------------------------------------------------

        let documentCategory = btn.data("document_category");

        let fileInput;

        if (documentCategory === "app_doc") {

            fileInput = row.find(".app-doc-file")[0];

        } else if (documentCategory === "cons_doc") {

            fileInput = row.find(".cons-doc-file")[0];

        } else {

            fileInput = btn
                .closest(".row, td")
                .find("input[type='file']")[0];
        }


        // --------------------------------------------------
        // ERROR BOX
        // --------------------------------------------------

        let errorBox;

        if (documentCategory === "app_doc") {

            errorBox = row.find(".app_doc_upload_error");

        } else if (documentCategory === "cons_doc") {

            errorBox = row.find(".cons_doc_upload_error");

        } else {

            errorBox = btn
                .closest(".row, td")
                .find(".Doc_upload_error");
        }

        errorBox.text("").hide();


        // --------------------------------------------------
        // FILE VALIDATION
        // --------------------------------------------------

        if (!fileInput || !fileInput.files.length) {

            errorBox.text("Please select a file").show();

            return;
        }

        let file = fileInput.files[0];

        // PDF validation
        if (file.type !== "application/pdf" &&
            !file.name.toLowerCase().endsWith(".pdf")) {

            errorBox.text("Please upload a PDF file").show();

            return;
        }

        // Maximum 250 KB
        if (file.size > 250 * 1024) {

            errorBox.text("File size must be less than 250 KB").show();

            fileInput.value = "";

            return;
        }


        // --------------------------------------------------
        // EXISTING FILE LINK
        // --------------------------------------------------

        let fileLink;

        if (documentCategory === "app_doc") {

            fileLink = row
                .find(".app-doc-file")
                .siblings(".file-link");

        } else if (documentCategory === "cons_doc") {

            fileLink = row
                .find(".cons-doc-file")
                .siblings(".file-link");

        } else {

            fileLink = row.find(".file-link");
        }


        // --------------------------------------------------
        // FORM DATA
        // --------------------------------------------------

        let formData = new FormData();

        formData.append(
            fileInput.name,
            fileInput.files[0]
        );


        // --------------------------------------------------
        // QC CODE
        // --------------------------------------------------

        let staffRow = btn
            .closest("tr.qc-upload-row")
            .prev("tr.staffqc-fields");

        let qcCode = btn.attr("data-qc_code");

        formData.append("qc_code", qcCode || "");


        // --------------------------------------------------
        // LOGIN ID
        // --------------------------------------------------

        formData.append(
            "login_id",
            btn.data("login_id")
        );


        // --------------------------------------------------
        // RECORD ID
        // --------------------------------------------------

        formData.append(
            "record_id",
            $("input[name='record_id']").val()
        );


        // --------------------------------------------------
        // OTHER DATA
        // --------------------------------------------------

        formData.append(
            "module",
            btn.data("module")
        );

        formData.append(
            "equip_code",
            btn.data("equip_code") || ""
        );

        formData.append(
            "ownership_type",
            btn.data("ownership_type") || ""
        );

        formData.append(
            "document_category",
            documentCategory
        );

        formData.append(
            "document_sub_category",
            btn.data("document_sub_category")
        );

        formData.append(
            "form_code",
            btn.data("form_code")
        );


        // --------------------------------------------------
        // ROW INDEX
        // --------------------------------------------------

        let rowIndex = btn.attr("data-row-index");

        // QC/QSC appointment and consent documents
        if (
            documentCategory === "app_doc" ||
            documentCategory === "cons_doc"
        ) {

            let $section = $("#staffqc_datasection");

            rowIndex = rowIndex ||
                $section.attr("data-edit-row-index") ||
                "";

            if (!rowIndex || !/^\d+$/.test(String(rowIndex))) {

                $section.find(".staff-verify-error").text(
                    "Staff row index is missing. Please edit the staff row again."
                );

                return;
            }
        }

        // Append row index only once
        if (
            rowIndex !== undefined &&
            rowIndex !== null &&
            rowIndex !== ""
        ) {

            formData.append("row_index", rowIndex);
        }


        // --------------------------------------------------
        // STATIC VALUES
        // --------------------------------------------------

        let applType = $("#appl_type").val()?.trim() || "";

        formData.append("form_name", "A");

        formData.append("license_name", "EA");

        formData.append("appl_type", applType);


        // --------------------------------------------------
        // AJAX UPLOAD
        // --------------------------------------------------

        $.ajax({

            url: BASE_URL + "/uploadownershipdeed",

            type: "POST",

            data: formData,

            processData: false,

            contentType: false,

            headers: {
                "X-CSRF-TOKEN": $('meta[name="csrf-token"]').attr("content")
            },


            // --------------------------------------------------
            // SUCCESS
            // --------------------------------------------------

            success: function (res) {

                if (
                    res.status !== "success" ||
                    !res.files ||
                    !res.files.length
                ) {

                    errorBox.text("Upload failed").show();

                    return;
                }

                let uploadedFile = res.files[0];

                let fileUrl = uploadedFile.file_url;

                let subCategory = btn.data("document_sub_category");


                if (!fileUrl) {

                    errorBox.text("Uploaded file URL is missing").show();

                    return;
                }


                // --------------------------------------------------
                // EXISTING EQUIPMENT DOCUMENT
                // --------------------------------------------------

                if (btn.closest("td").length) {

                    let $cell = btn.closest("td");

                    // Replace only the document link in this cell
                    let $container = $cell.find(".row").first();

                    if (!$container.length) {
                        $container = $cell;
                    }

                    $container.find(".file-link, .uploaded-file").remove();

                    updateDocumentLink($container, fileUrl);

                    $cell.find(".Doc_upload_error").text("").hide();
                }


                // --------------------------------------------------
                // QUALIFICATION PROOF (OED)
                // --------------------------------------------------

                else if (subCategory === "OED") {

                    let $section = btn.closest(
                        "#proprietor-sectionfresh, #partnersfill-section, #directorfill-section"
                    );

                    let $parent = btn
                        .closest(".col-md-7")
                        .parent();

                    let $container = $parent.find(".file-link").first();

                    if (!$container.length) {
                        $container = $parent;
                    }

                    updateDocumentLink($container, fileUrl);

                    $section.attr("data-existing-file", fileUrl);

                    window.uploadedFilePath = fileUrl;
                }


                // --------------------------------------------------
                // AGE PROOF (AP)
                // --------------------------------------------------

                else if (subCategory === "AP") {

                    let $section = btn.closest(
                        "#proprietor-sectionfresh, #partnersfill-section, #directorfill-section"
                    );

                    let $parent = btn.closest(".col-md-7").parent();

                    let $container = $parent.find(".age-file-link").first();

                    if (!$container.length) {
                        $container = $('<div class="col-md-12 col-12 age-file-link"></div>');
                        $parent.append($container);
                    }

                    updateDocumentLink($container, fileUrl);

                    $section.find(".age_proof_error").text("").hide();

                    $section.attr("data-existing-age-file", fileUrl);

                    window.uploadedAgeFilePath = fileUrl;
                }

                // --------------------------------------------------
                // OWNERSHIP DOCUMENT (OD)
                // --------------------------------------------------

                else if (subCategory === "OD") {

                    let $container = btn
                        .closest(".row")
                        .parent()
                        .parent();

                    updateDocumentLink($container, fileUrl);
                }


                // --------------------------------------------------
                // BSD / APD
                // --------------------------------------------------

                else if (
                    subCategory === "BSD" ||
                    subCategory === "APD"
                ) {

                    let $container = btn
                        .closest(".row")
                        .parent();

                    updateDocumentLink($container, fileUrl);
                }


                // --------------------------------------------------
                // OTHER DOCUMENT (OHD)
                // --------------------------------------------------

                else if (subCategory === "OHD") {

                    let $container = btn.closest(".file_upload");

                    if (!$container.length) {
                        $container = btn.closest(".row");
                    }

                    updateDocumentLink($container, fileUrl);
                }


                // --------------------------------------------------
                // SPECIMEN SIGNATURE (SS)
                // --------------------------------------------------

                else if (subCategory === "SS") {

                    let $row = btn.closest("tr");

                    let $container = $row
                        .find("td")
                        .eq(4)
                        .find(".row");

                    if (!$container.length) {
                        $container = $row.find("td").eq(4);
                    }

                    updateDocumentLink($container, fileUrl);

                    $row.find(".Doc_upload_error")
                        .text("")
                        .hide();

                    $row.find('input[name="specimen_sign[]"]')
                        .removeClass("is-invalid");
                }


                // --------------------------------------------------
                // QC / QSC APPOINTMENT & CONSENT DOCUMENTS
                // --------------------------------------------------

                else {

                    errorBox.text("").hide();

                    if (documentCategory === "app_doc") {

                        let $input = row.find(".app-doc-file");

                        let $container = $input.siblings(".file-link").first();

                        if (!$container.length) {

                            $container = $('<div class="file-link mt-2"></div>');

                            $input.parent().append($container);
                        }

                        updateDocumentLink($container, fileUrl);

                    } else if (documentCategory === "cons_doc") {

                        let $input = row.find(".cons-doc-file");

                        let $container = $input.siblings(".file-link").first();

                        if (!$container.length) {

                            $container = $('<div class="file-link mt-2"></div>');

                            $input.parent().append($container);
                        }

                        updateDocumentLink($container, fileUrl);
                    }
                }


                // --------------------------------------------------
                // CLEAR FILE INPUT
                // --------------------------------------------------

                fileInput.value = "";


                // --------------------------------------------------
                // SAVE UPLOADED PATH
                // --------------------------------------------------

                if (documentCategory === "app_doc") {

                    row.find("input.app_doc").val(fileUrl);
                }

                if (documentCategory === "cons_doc") {

                    row.find("input.cons_doc").val(fileUrl);
                }

            },


            // --------------------------------------------------
            // AJAX ERROR
            // --------------------------------------------------

            error: function (xhr) {

                let container = btn.closest("td").length
                    ? btn.closest("td")
                    : btn.closest(".row");

                let currentErrorBox = container.find(".Doc_upload_error");

                if (documentCategory === "app_doc") {

                    currentErrorBox = row.find(".app_doc_upload_error");

                } else if (documentCategory === "cons_doc") {

                    currentErrorBox = row.find(".cons_doc_upload_error");
                }

                let msg = "Upload failed";

                if (xhr.status === 413) {

                    msg = "File size must be less than 250 KB";

                } else if (xhr.responseJSON?.errors) {

                    msg = Object.values(xhr.responseJSON.errors)[0][0];

                } else if (xhr.responseJSON?.message) {

                    msg = xhr.responseJSON.message;
                }

                currentErrorBox.text(msg).show();
            }

        });

    });


    // ------------------------Submit form---------------------------------------

    $(document).ready(function () {

        let ownershipType = $("#ownership_type_select").val();

        // Hide all sections first
        $("#partnershipdeed, #directormom, #proprietor-sectionfresh, #directorfill-section, #partnersfill-section, #proprietor-section, #partner-section, #director-section").hide();

        // Partnership
        if (ownershipType === "pt") {

            $("#partnershipdeed").slideDown();
            $("#partner-section").slideDown();

        }

        // Private / Public / Limited / Director
        else if (
            ownershipType === "pvt" ||
            ownershipType === "public" ||
            ownershipType === "ltd"
        ) {

            $("#directormom").slideDown();
            $("#director-section").slideDown();

        }

        // Proprietorship
        else if (ownershipType === "pr") {

            $("#proprietor-section").slideDown();

        }

        function toggleOwnershipDocLink(type) {
            var needsDoc = ["pt", "pvt", "public", "ltd"].indexOf(type) !== -1;
            var $link = $("#ownership-doc-link");
            if (!$link.length) {
                return;
            }
            if (needsDoc && $link.find("a").length) {
                $link.removeClass("d-none");
            } else {
                $link.addClass("d-none");
            }
        }

        toggleOwnershipDocLink(ownershipType);

        $("#ownership_type_select").on("change", function () {
            toggleOwnershipDocLink($(this).val());
        });

    });


    $("#competency_form_a").on("submit", async function (e) {

        e.preventDefault();

        let formData = new FormData(this);
        let submitter = e.originalEvent?.submitter;
        let actionType = "submit";
        if ($(submitter).hasClass("save-draft")) {
            actionType = "draft";
        }

        $(".error").text("");
        let isValid = true;

        let isValiddraft = true;

        let applicantName = $("#applicant_name").val().trim();
        let addressLine1 = $("#address_line1").val()?.trim() || "";
        let addressLine2 = $("#address_line2").val()?.trim() || "";
        let city = $("#city").val()?.trim() || "";
        let state = $("#state").val()?.trim() || "";
        let district = $("#district").val()?.trim() || "";
        let pincode = $("#pincode").val()?.trim() || "";

        let license_number =
            $("input[name='license_number']").val()?.trim() || "";

        let appl_type =
            $("input[name='appl_type']").val()?.trim() || "";

        let old_application =
            $("input[name='old_application']").val()?.trim() || "";


        // alert(appl_type);

        formData.append("module", $("input[name='module']").val());
        formData.append("appl_type", $("input[name='appl_type']").val());
        // formData.append("license_name", $("input[name='upload_license_name']").val());

        let addressInvalid =
            addressLine1 === "" ||
            city === "" ||
            state === "" ||
            (state === "Tamil Nadu" && district === "") ||
            pincode === "" ||
            !/^\d{6}$/.test(pincode);


        if (applicantName === "" || addressInvalid) {

            Swal.fire({
                icon: "error",
                width: 450,
                text: "Fill Applicant Name and all mandatory Address fields correctly to Save."
            });

            if (applicantName === "") {
                $("#applicant_name_error").text("Name is required.");
            }

            if (addressLine1 === "") {
                $("#address_line1_error").text("Address Line 1 is required.");
            }

            if (city === "") {
                $("#city_error").text("Village / Town / City is required.");
            }

            if (state === "") {
                $("#state_error").text("State is required.");
            }

            if (state === "Tamil Nadu" && district === "") {
                $("#district_error").text("District is required.");
            }

            if (pincode === "") {
                $("#pincode_error").text("Pincode is required.");
            } else if (!/^\d{6}$/.test(pincode)) {
                $("#pincode_error").text("Enter a valid 6-digit Pincode.");
            }

            $(".nav-item").each(function () {
                if ($(this).text().trim() === "Basic Details") {
                    $(this).addClass("tab-error-bg");
                    $(this).trigger("click");
                }
            });

            const ownershipNotice = document.querySelector(".text-red");

            if (ownershipNotice) {
                ownershipNotice.style.color = "red";
                ownershipNotice.style.fontWeight = "bold";
                ownershipNotice.scrollIntoView({
                    behavior: "smooth",
                    block: "center",
                });
            }

            return;
            isValid = false;
        }

        // Clear errors when entering values
        $("#applicant_name").on("keyup", function () {
            if ($(this).val().trim() !== "") {
                $("#applicant_name_error").text("");
            }
        });

        $("#address_line1, #city, #pincode").on("input", function () {
            if ($(this).val().trim() !== "") {
                $("#" + this.id + "_error").text("");
            }
        });

        $("#state, #district").on("change", function () {
            if ($(this).val().trim() !== "") {
                $("#" + this.id + "_error").text("");
            }
        });





        // -----------------------------------------

        let proprietor = [];

        // Collect all proprietor rows
        $("#proprietor-section tbody tr").each(function () {

            let $tr = $(this);
            let $tds = $tr.find("td");

            let id = $tr.data("id") || null;

            proprietor.push({

                id: id,

                proprietor_name:
                    $tds.eq(0).attr("data-name") ||
                    $tds.eq(0).find("input").val() ||
                    $tds.eq(0).text().trim(),

                fathers_name:
                    $tds.eq(1).text().trim(),

                dob:
                    $tds.eq(2).attr("data-dob") || "",

                age:
                    $tds.eq(2).attr("data-age") || "",

                proprietor_address:
                    $tds.eq(3).text().trim(),

                age_proof:
                    $tds.eq(2).attr("data-age_proof") || "",

                qualification:
                    $tds.eq(4).attr("data-qualification") || "",

                qualification_text:
                    $tds.eq(4).attr("data-qual_text") || "",

                qual_proof:
                    $tds.eq(4).attr("data-qual_proof") || "",

                present_business:
                    $tds.eq(5).text().trim(),

                competency:
                    $tds.eq(6).attr("data-competency") || "",

                competency_certno:
                    $tds.eq(6).attr("data-certno") || "",

                ccfirstissue:
                    $tds.eq(6).attr("data-ccfirstissue") || "",

                ccvalidityfrom:
                    $tds.eq(6).attr("data-ccvalidityfrom") || "",

                ccvalidityto:
                    $tds.eq(6).attr("data-ccvalidityto") || "",

                expverify:
                    $tds.eq(6).attr("data-expverify") || "",

                ownership_type:
                    $tds.eq(9).find("input[name='ownership_type[]']").val() ||
                    $tds.eq(9).attr("data-ownership") ||
                    "",

                row_index:
                    $tr.find("input[name='row_index[]']").val() ||
                    $tr.attr("data-row-index") ||
                    ""

            });

        });

        // Append proprietor JSON
        formData.append(
            "proprietor",
            JSON.stringify(proprietor)
        );

        // Append individually indexed proprietor data
        proprietor.forEach((p, index) => {

            formData.append(`proprietor_id[${index}]`, p.id ?? "");

            formData.append(`proprietor_name[${index}]`, p.proprietor_name);
            formData.append(`fathers_name[${index}]`, p.fathers_name);
            formData.append(`ownership_type[${index}]`, p.ownership_type);

            formData.append(`age[${index}]`, p.age);
            formData.append(`dob[${index}]`, p.dob);

            formData.append(
                `proprietor_address[${index}]`,
                p.proprietor_address
            );

            formData.append(`qualification[${index}]`, p.qualification);
            formData.append(`qual_text[${index}]`, p.qualification_text);

            formData.append(`present_business[${index}]`, p.present_business);

            formData.append(`competency[${index}]`, p.competency);

            formData.append(
                `competency_certno[${index}]`,
                p.competency_certno
            );

            formData.append(`ccfirstissue[${index}]`, p.ccfirstissue);

            formData.append(
                `ccvalidityfrom[${index}]`,
                p.ccvalidityfrom
            );

            formData.append(
                `ccvalidityto[${index}]`,
                p.ccvalidityto
            );

            formData.append(`expverify[${index}]`, p.expverify);

            formData.append(`age_proof[${index}]`, p.age_proof);
            formData.append(`qual_proof[${index}]`, p.qual_proof);

            formData.append(`row_index[${index}]`, p.row_index);

        });

        // partner push-----------------
        let partners = [];

        // Collect all partner rows
        $("#partner-section table tbody tr").each(function () {

            let $tr = $(this);
            let $tds = $tr.find("td");

            let id = $tr.data("id") || null;

            partners.push({

                id: id,

                proprietor_name:
                    $tds.eq(0).attr("data-name") ||
                    $tds.eq(0).find("input").val() ||
                    $tds.eq(0).text().trim(),

                fathers_name:
                    $tds.eq(1).text().trim(),

                dob:
                    $tds.eq(2).attr("data-dob") || "",

                age:
                    $tds.eq(2).attr("data-age") || "",

                age_proof:
                    $tds.eq(2).attr("data-age_proof") || "",

                qual_proof:
                    $tds.eq(4).attr("data-qual_proof") || "",

                proprietor_address:
                    $tds.eq(3).text().trim(),

                qualification:
                    $tds.eq(4).attr("data-qualification") || "",

                qualification_text:
                    $tds.eq(4).attr("data-qual_text") || "",

                present_business:
                    $tds.eq(5).text().trim(),

                competency:
                    $tds.eq(6).attr("data-competency") || "",

                competency_certno:
                    $tds.eq(6).attr("data-certno") || "",

                ccfirstissue:
                    $tds.eq(6).attr("data-ccfirstissue") || "",

                ccvalidityfrom:
                    $tds.eq(6).attr("data-ccvalidityfrom") || "",

                ccvalidityto:
                    $tds.eq(6).attr("data-ccvalidityto") || "",

                ccverify:
                    $tds.eq(6).attr("data-ccverify") ?? "",

                ownership_type:
                    $tds.eq(7).find("input[name='ownership_type[]']").val() ||
                    $tds.eq(7).attr("data-ownership") ||
                    "pt",

                row_index:
                    $tr.attr("data-row-index") || ""

            });
        });

        // Append partners JSON
        formData.append(
            "partners",
            JSON.stringify(partners)
        );

        // Append individually indexed partner data
        partners.forEach((p, index) => {

            formData.append(`partner_id[${index}]`, p.id ?? "");

            formData.append(
                `partner_name[${index}]`,
                p.proprietor_name
            );

            formData.append(
                `partner_fathers_name[${index}]`,
                p.fathers_name
            );

            formData.append(
                `partner_ownership_type[${index}]`,
                p.ownership_type
            );

            formData.append(`partner_age[${index}]`, p.age);
            formData.append(`partner_dob[${index}]`, p.dob);

            formData.append(
                `partner_proprietor_address[${index}]`,
                p.proprietor_address
            );

            formData.append(
                `partner_qualification[${index}]`,
                p.qualification
            );

            formData.append(
                `partner_qual_text[${index}]`,
                p.qualification_text
            );

            formData.append(
                `partner_present_business[${index}]`,
                p.present_business
            );

            formData.append(
                `partner_competency[${index}]`,
                p.competency
            );

            formData.append(
                `partner_competency_certno[${index}]`,
                p.competency_certno
            );

            formData.append(
                `partner_ccfirstissue[${index}]`,
                p.ccfirstissue
            );

            formData.append(
                `partner_ccvalidityfrom[${index}]`,
                p.ccvalidityfrom
            );

            formData.append(
                `partner_ccvalidityto[${index}]`,
                p.ccvalidityto
            );

            formData.append(
                `partner_ccverify[${index}]`,
                p.ccverify
            );

            formData.append(
                `partner_age_proof[${index}]`,
                p.age_proof
            );

            formData.append(
                `partner_qual_proof[${index}]`,
                p.qual_proof
            );

            formData.append(
                `partner_row_index[${index}]`,
                p.row_index
            );

        });
        // ------------director push--------------

     // ------------director push--------------
let directors = [];

// Collect all director rows
$("#director-section table tbody tr").each(function () {

    let $tr = $(this);
    let $tds = $tr.find("td");

    let id = $tr.attr("data-id") || $tr.data("id") || null;

    directors.push({

        id: id,

        proprietor_name:
            $tds.eq(0).attr("data-name") ||
            $tds.eq(0).find("input").val() ||
            $tds.eq(0).text().trim(),

        managing_director:
            $tds.eq(0).attr("data-managing_director") || "NO",

        fathers_name:
            $tds.eq(1).text().trim(),

        dob:
            $tds.eq(2).attr("data-dob") || "",

        age:
            $tds.eq(2).attr("data-age") || "",

        age_proof:
            $tds.eq(2).attr("data-age_proof") || "",

        qual_proof:
            $tds.eq(4).attr("data-qual_proof") || "",

        proprietor_address:
            $tds.eq(3).text().trim(),

        qualification:
            $tds.eq(4).attr("data-qualification") || "",

        qualification_text:
            $tds.eq(4).attr("data-qual_text") || "",

        present_business:
            $tds.eq(5).text().trim(),

        competency:
            $tds.eq(6).attr("data-competency") || "no",

        competency_certno:
            $tds.eq(6).attr("data-certno") || "",

        ccfirstissue:
            $tds.eq(6).attr("data-ccfirstissue") || "",

        ccvalidityfrom:
            $tds.eq(6).attr("data-ccvalidityfrom") || "",

        ccvalidityto:
            $tds.eq(6).attr("data-ccvalidityto") || "",

        ccverify:
            $tds.eq(6).attr("data-ccverify") || "",

        ownership_type:
            $tds.eq(7).find("input[name='ownership_type[]']").val() ||
            $tds.eq(7).attr("data-ownership") ||
            "dr",

        row_index:
            $tr.attr("data-row-index") || ""

    });

});

// ==========================================
// MANAGING DIRECTOR VALIDATION
// Keep only one Managing Director
// ==========================================

let managingDirectorFound = false;

directors.forEach((director) => {

    if (
        String(director.managing_director).toLowerCase() === "yes"
    ) {

        if (managingDirectorFound) {
            director.managing_director = "NO";
        } else {
            director.managing_director = "YES";
            managingDirectorFound = true;
        }

    } else {
        director.managing_director = "NO";
    }

});

// ==========================================
// APPEND DIRECTORS JSON
// ==========================================

formData.append(
    "directors",
    JSON.stringify(directors)
);

// ==========================================
// APPEND INDIVIDUAL DIRECTOR DATA
// ==========================================

directors.forEach((p, index) => {

    formData.append(`director_id[${index}]`, p.id ?? "");

    formData.append(`director_name[${index}]`, p.proprietor_name);

    formData.append(
        `director_managing_director[${index}]`,
        p.managing_director
    );

    formData.append(
        `director_fathers_name[${index}]`,
        p.fathers_name
    );

    formData.append(
        `director_ownership_type[${index}]`,
        "dr"
    );

    formData.append(`director_age[${index}]`, p.age);
    formData.append(`director_dob[${index}]`, p.dob);

    formData.append(
        `director_proprietor_address[${index}]`,
        p.proprietor_address
    );

    formData.append(
        `director_qualification[${index}]`,
        p.qualification
    );

    formData.append(
        `director_qual_text[${index}]`,
        p.qualification_text
    );

    formData.append(
        `director_present_business[${index}]`,
        p.present_business
    );

    formData.append(
        `director_competency[${index}]`,
        p.competency
    );

    formData.append(
        `director_competency_certno[${index}]`,
        p.competency_certno
    );

    formData.append(
        `director_ccfirstissue[${index}]`,
        p.ccfirstissue
    );

    formData.append(
        `director_ccvalidityfrom[${index}]`,
        p.ccvalidityfrom
    );

    formData.append(
        `director_ccvalidityto[${index}]`,
        p.ccvalidityto
    );

    formData.append(
        `director_ccverify[${index}]`,
        p.ccverify
    );

    formData.append(
        `director_age_proof[${index}]`,
        p.age_proof
    );

    formData.append(
        `director_qual_proof[${index}]`,
        p.qual_proof
    );

    formData.append(
        `director_row_index[${index}]`,
        p.row_index
    );

});

        // let directors = [];

        // $("#director-section table tbody tr").each(function () {

        //     let $tr = $(this);
        //     let $tds = $tr.find("td");

        //     directors.push({

        //         id: $tr.data("id") || null,

        //         proprietor_name:
        //             $tds.eq(0).attr("data-name") ||
        //             $tds.eq(0).find(".director-name").text().trim() ||
        //             $tds.eq(0).find("input").val()?.trim() ||
        //             "",

        //         managing_director:
        //             $tds.eq(0).attr("data-managing_director") || "no",

        //         row_index: $tr.attr("data-row-index") || "",

        //         fathers_name: $tds.eq(1).text().trim(),

        //         dob: $tds.eq(2).attr("data-dob") || "",
        //         age: $tds.eq(2).attr("data-age") || "",

        //         age_proof: $tds.eq(2).attr("data-age_proof") || "",
        //         qual_proof: $tds.eq(4).attr("data-qual_proof") || "",

        //         proprietor_address: $tds.eq(3).text().trim(),

        //         qualification: $tds.eq(4).attr("data-qualification") || "",
        //         qualification_text: $tds.eq(4).attr("data-qual_text") || "",

        //         present_business: $tds.eq(5).text().trim(),

        //         competency: $tds.eq(6).attr("data-competency") || "",
        //         competency_certno: $tds.eq(6).attr("data-certno") || "",
        //         ccfirstissue: $tds.eq(6).attr("data-ccfirstissue") || "",
        //         ccvalidityfrom: $tds.eq(6).attr("data-ccvalidityfrom") || "",
        //         ccvalidityto: $tds.eq(6).attr("data-ccvalidityto") || "",
        //         ccverify: $tds.eq(6).attr("data-ccverify") ?? "",

        //         ownership_type:
        //             $tds.eq(7).find("input[name='ownership_type[]']").val() ||
        //             $tds.eq(7).attr("data-ownership") ||
        //             ""
        //     });
        // });

        // formData.append("directors", JSON.stringify(directors));

        // directors.forEach((p, index) => {

        //     formData.append(`director_id[${index}]`, p.id ?? "");
        //     formData.append(`director_name[${index}]`, p.proprietor_name);
        //     formData.append(`director_managing_director[${index}]`, p.managing_director);

        //     formData.append(`director_fathers_name[${index}]`, p.fathers_name);
        //     formData.append(`director_ownership_type[${index}]`, p.ownership_type);

        //     formData.append(`director_age[${index}]`, p.age);
        //     formData.append(`director_dob[${index}]`, p.dob);
        //     formData.append(`director_proprietor_address[${index}]`, p.proprietor_address);

        //     formData.append(`director_qualification[${index}]`, p.qualification);
        //     formData.append(`director_qual_text[${index}]`, p.qualification_text);
        //     formData.append(`director_present_business[${index}]`, p.present_business);

        //     formData.append(`director_competency[${index}]`, p.competency);
        //     formData.append(`director_competency_certno[${index}]`, p.competency_certno);
        //     formData.append(`director_ccfirstissue[${index}]`, p.ccfirstissue);
        //     formData.append(`director_ccvalidityfrom[${index}]`, p.ccvalidityfrom);
        //     formData.append(`director_ccvalidityto[${index}]`, p.ccvalidityto);

        //     formData.append(`director_age_proof[${index}]`, p.age_proof);
        //     formData.append(`director_qual_proof[${index}]`, p.qual_proof);
        //     formData.append(`director_ccverify[${index}]`, p.ccverify);

        //     formData.append(`director_row_index[${index}]`, p.row_index);
        // });
        // If draft and basic checks failed → stop right here
        if (actionType === "draft" && !isValid) {
            return false;
        }

        const allowedTypessize = ["application/pdf"];
        const maxdocSize = 250 * 1024;

        const aadhaarInputFile = document.querySelector(
            'input[type="file"]#aadhaar_doc',
        );
        const aadhaarInputHidden = document.querySelector(
            'input[type="hidden"]#aadhaar_doc',
        );

        let aadhaarFilePresent = false;

        if (aadhaarInputHidden && aadhaarInputHidden.value.trim() !== "") {
            aadhaarFilePresent = true;
        }

        // Aadhaar file validation
        if (aadhaarInputFile && aadhaarInputFile.offsetParent !== null) {
            const file = aadhaarInputFile.files[0];

            if (file) {
                // Check file type and size
                if (!allowedTypessize.includes(file.type)) {
                    $(".aadhaar_doc_error").text("Only PDF files are allowed.");
                    isValid = false;

                    return false;
                } else if (file.size > maxdocSize) {
                    $(".aadhaar_doc_error").text(
                        "File size Permitted Only 5 to 250 KB",
                    );
                    isValid = false;

                    return false;
                } else {
                    $(".aadhaar_doc_error").text("");
                    aadhaarFilePresent = true;
                }
            }
        }

        // PAN

        const panInputFile = document.querySelector(
            'input[type="file"]#pancard_doc',
        );
        const panInputHidden = document.querySelector(
            'input[type="hidden"]#pancard_doc',
        );

        let panFilePresent = false;

        if (panInputHidden && panInputHidden.value.trim() !== "") {
            panFilePresent = true;
        }

        // Aadhaar file validation
        if (panInputFile && panInputFile.offsetParent !== null) {
            const file = panInputFile.files[0];

            if (file) {
                // Check file type and size
                if (!allowedTypessize.includes(file.type)) {
                    $("#pancard_doc_error").text("Only PDF files are allowed.");
                    isValid = false;

                    return false;
                } else if (file.size > maxdocSize) {
                    $("#pancard_doc_error").text(
                        "File size Permitted Only 5 to 250 KB",
                    );
                    isValid = false;

                    return false;
                } else {
                    $("#pancard_doc_error").text("");
                    panFilePresent = true;
                }
            }
        }

        const gstInputFile = document.querySelector('input[type="file"]#gst_doc');
        const gstInputHidden = document.querySelector(
            'input[type="hidden"]#gst_doc',
        );

        let gstFilePresent = false;

        if (gstInputHidden && gstInputHidden.value.trim() !== "") {
            gstFilePresent = true;
        }

        // Aadhaar file validation
        if (gstInputFile && gstInputFile.offsetParent !== null) {
            const file = gstInputFile.files[0];

            if (file) {
                // Check file type and size
                if (!allowedTypessize.includes(file.type)) {
                    $("#gst_doc_error").text("Only PDF files are allowed.");
                    isValid = false;

                    return false;
                } else if (file.size > maxdocSize) {
                    $("#gst_doc_error").text(
                        "File size Permitted Only 5 to 250 KB",
                    );
                    isValid = false;

                    return false;
                } else {
                    $("#gst_doc_error").text("");
                    panFilePresent = true;
                }
            }
        }

        // Clear errors on file change
        $("#aadhaar_doc").on("change", function () {
            $("#aadhaar_doc_error").text("");
        });

        $("#pancard_doc").on("change", function () {
            $("#pancard_doc_error").text("");
        });

        $("#gst_doc").on("change", function () {
            $("#gst_doc_error").text("");
        });

        if (isValiddraft) {
            if (actionType === "draft") {
                submitFormAFinal(formData, actionType);
                return;
            }
        }
        // -----------------------------------------

        let ownershipType = $("#ownership_type_select").val();
        // alert(ownershipType);
        // Validate ONLY if not draft
        if (ownershipType === "1") {

            $("#ownership_type_error").text("Please select an ownership type");

            $(".nav-item").each(function () {
                if ($(this).text().trim() === "Basic Details") {
                    $(this).addClass("tab-error-bg");
                    $(this).trigger("click");
                }
            });

            const ownershipNotice = document.querySelector(".text-red");
            if (ownershipNotice) {
                ownershipNotice.style.color = "red";
                ownershipNotice.style.fontWeight = "bold";
                ownershipNotice.scrollIntoView({
                    behavior: "smooth",
                    block: "center",
                });
            }
            // Smooth scroll to the input field
            document
                .getElementById("ownership_type_select")
                .scrollIntoView({ behavior: "smooth", block: "center" });
            isValid = false;
            return;
        } else {
            $("#ownership_type_error").text("");
        }

        // Clear error when user selects a valid option
        $("#ownership_type_select").on("change", function () {
            if ($(this).val() !== "0") {
                $("#ownership_type_error").text("");
            }
        });

        // --------------ownership doc error-----------------------
        function activateBasicDetailsTab() {
            $(".nav-item").each(function () {
                if ($(this).text().trim() === "Basic Details") {
                    $(this).addClass("tab-error-bg");
                    $(this).trigger("click");
                }
            });

            const ownershipNotice = document.querySelector(".text-red");
            if (ownershipNotice) {
                ownershipNotice.style.color = "red";
                ownershipNotice.style.fontWeight = "bold";
                ownershipNotice.scrollIntoView({
                    behavior: "smooth",
                    block: "center",
                });
            }
        }

        // Clear previous errors
        $("#partnership_deed_error").text("");
        $("#director_mom_error").text("");

        // Get file link container
        let ownershipFileLink = $("#ownership-doc-link a").length; // check if any file link exists

        // ================= PARTNERSHIP =================
        if (ownershipType === "pt") {
            if (ownershipFileLink === 0) {
                activateBasicDetailsTab();

                $("#partnership_deed_error").text("Partnership Deed is required");

                document
                    .getElementById("partnershipdeed")
                    .scrollIntoView({ behavior: "smooth", block: "center" });

                isValid = false;
                return;
            }
        }

        // ================= PRIVATE / LTD =================
        else if (ownershipType === "pvt" || ownershipType === "ltd") {

            // alert(ownershipFileLink);
            if (ownershipFileLink === 0) {
                activateBasicDetailsTab();

                $("#director_mom_error").text("Director MOM is required");

                document
                    .getElementById("directormom")
                    .scrollIntoView({ behavior: "smooth", block: "center" });

                isValid = false;
                return;
            }
        }

        // ---------------------ownership type validation------------------------------
        if (
            proprietor.length === 0 &&
            partners.length === 0 &&
            directors.length === 0
        ) {
            Swal.fire({
                icon: "error",
                width: 450,
                title: "Missing Details",
                text: "Please choose an ownership type and enter details for Proprietor, Partner, or Director in Basic Detail Section.",
            });

            $(".nav-item").each(function () {
                if ($(this).text().trim() === "Basic Details") {
                    $(this).addClass("tab-error-bg");
                    $(this).trigger("click"); // switch to Basic Details tab
                }
            });

            const ownershipNotice = document.querySelector(".text-red");
            if (ownershipNotice) {
                ownershipNotice.style.color = "red";
                ownershipNotice.style.fontWeight = "bold";
                ownershipNotice.scrollIntoView({
                    behavior: "smooth",
                    block: "center",
                });
            }

            return;
        }



        // ------------------ 3. Previous Contractor License ------------------
        let previousSelected = $(
            'input[name="previous_contractor_license"]:checked'
        ).val();

        if (!previousSelected) {

            $("#previous_contractor_license_error").text(
                "Select Yes or No for previous application."
            );

            isValid = false;

            showBasicDetailsTab();

        } else if (previousSelected === "yes") {

            let prevAppNo = $("#previous_application_number").val().trim();

            $("#previous_application_number").next(".error").remove();
            $("#previous_application_number_error").remove();

            if (prevAppNo === "") {

                $("#previous_application_number").after(
                    '<span class="error text-danger d-block">' +
                    'Previous Licence Number is required.' +
                    '</span>'
                );

                isValid = false;

                showBasicDetailsTab();

            } else if (!/^(EA|L)/i.test(prevAppNo)) {

                $("#previous_application_number").after(
                    '<span id="previous_application_number_error" class="error text-danger d-block">' +
                    'License number must start with "EA" or "L".' +
                    '</span>'
                );

                $("#previous_application_number").addClass("input-error");

                isValid = false;

                showBasicDetailsTab();

                document
                    .getElementById("previous_application_number")
                    .scrollIntoView({
                        behavior: "smooth",
                        block: "center"
                    });

                return;
            }

            // First Issue
            let firstIssue = $("#previous_validity_first_issue").val().trim();

            $("#previous_validity_first_issue").next(".error").remove();

            if (firstIssue === "") {

                $("#previous_validity_first_issue").after(
                    '<span class="error text-danger d-block">' +
                    'Licence Date of First Issue is required.' +
                    '</span>'
                );

                isValid = false;

                showBasicDetailsTab();
            }

            // Validity From
            let validityFrom = $("#previous_validity_from").val().trim();

            $("#previous_validity_from").next(".error").remove();

            if (validityFrom === "") {

                $("#previous_validity_from").after(
                    '<span class="error text-danger d-block">' +
                    'Licence Validity From is required.' +
                    '</span>'
                );

                isValid = false;

                showBasicDetailsTab();
            }

            // Validity To
            let validityTo = $("#previous_validity_to").val().trim();

            $("#previous_validity_to").next(".error").remove();

            if (validityTo === "") {

                $("#previous_validity_to").after(
                    '<span class="error text-danger d-block">' +
                    'Licence Validity To is required.' +
                    '</span>'
                );

                isValid = false;

                showBasicDetailsTab();
            }
        }

        $('input[name="previous_contractor_license"]').on("change", function () {
            $("#previous_contractor_license_error").text("");
        });

        $("#previous_application_number").on("keyup", function () {
            $(this).next(".error").remove();
            $("#previous_application_number_error").remove();
            $(this).removeClass("input-error");
        });

        $("#previous_validity_first_issue").on("change", function () {
            $(this).next(".error").remove();
        });

        $("#previous_validity_from").on("change", function () {
            $(this).next(".error").remove();
        });

        $("#previous_validity_to").on("change", function () {
            $(this).next(".error").remove();
        });

        function showBasicDetailsTab() {
            $(".nav-item").each(function () {

                if ($(this).text().trim() === "Basic Details") {

                    $(this).addClass("tab-error-bg");

                    $(this).trigger("click");

                    return false;
                }

            });
        }
        // ======================================================
        // 5A STAFF QC/QSC VALIDATION - FIRST PRIORITY
        // ======================================================

        // ======================================================
        // QC / QSC STAFF VALIDATION
        // ======================================================

    let qcStaffRecords = [];

    // ==========================================================
    // FUNCTION: SHOW ERROR UNDER QC/QSC TABLE ROWS
    // ==========================================================

        function showQCStaffError(staff, message) {

            // Remove previous error row
            $("#qc_staff_error_row").remove();

            let $errorRow = $("<tr>", {
                id: "qc_staff_error_row",
                class: "qc-staff-age-error"
            });

            let $errorCell = $("<td>", {
                colspan: 8,
                class: "text-danger fw-bold"
            });

            let details = `
                <div class="mb-1 text-center">
                    <strong>CC Number:</strong> ${escapeHtml(staff.staff_cc_no)}
                
                    <strong>Date of First Issue:</strong> ${escapeHtml(staff.staff_cc_first_issue)}
               
                    <strong>Validity From:</strong> ${escapeHtml(staff.staff_cc_validity_from)}
                
                    <strong>Validity To:</strong> ${escapeHtml(staff.staff_cc_validity_to)}
                </div>
                <div class="text-danger fw-bold mt-2 text-center">
                    ${escapeHtml(message)}
                </div>
            `;

            $errorCell.html(details);
            $errorRow.append($errorCell);

            $("#staffqc-records").append($errorRow);

            $("#qc-staff-table").addClass("qc-table-error");
        }

        function escapeHtml(value) {
            return $("<div>").text(value || "-").html();
        }

    // ==========================================================
    // GET ALL QC / QSC STAFF ROWS
    // ==========================================================

    $("#staffqc-records tr.staffqc-record").each(function (index) {

        let $tr = $(this);

        // CATEGORY
        let category = $tr
            .find('input[name="staffqc_category[]"]')
            .val();

        // FALLBACK
        if (!category) {
            category = $tr
                .find('input[name^="staffqc_category["]')
                .val();
        }

        if (!category) {
            category = $tr
                .find(".staffqc_category")
                .val();
        }

        if (!category) {
            category = $tr.find("td:eq(1)").text().trim();
        }

        category = String(category || "")
            .trim()
            .toUpperCase();


        // ONLY QC / QSC
        if (category !== "QC" && category !== "QSC") {
            return;
        }


        // CREATE RECORD
        let record = {

            id:
                $tr.attr("data-id") ||
                $tr.data("id") ||
                null,

            staffqc_category: category,

            // CERTIFICATE HOLDER NAME
            certificate_holder_name:
                $tr.find('input[name="certificate_holder_name[]"]').val()
                ||
                $tr.find('input[name^="certificate_holder_name["]').val()
                ||
                $tr.find(".certificate_holder_name").val()
                ||
                $tr.find(".certificate-holder-name").text().trim()
                ||
                $tr.find("td:eq(2)").text().trim()
                ||
                "",

            // CERTIFICATE NUMBER
            staff_cc_no:
                $tr.find('input[name="staff_cc_no[]"]').val()
                ||
                $tr.find('input[name^="staff_cc_no["]').val()
                ||
                $tr.find(".staff_cc_no").val()
                ||
                $tr.find(".cc_number").val()
                ||
                "",

            // FIRST ISSUE
            staff_cc_first_issue:
                $tr.find('input[name="staff_cc_first_issue[]"]').val()
                ||
                $tr.find('input[name^="staff_cc_first_issue["]').val()
                ||
                $tr.find(".staff_cc_first_issue").val()
                ||
                $tr.find(".cc_firstissue").val()
                ||
                "",

            // VALIDITY FROM
            staff_cc_validity_from:
                $tr.find('input[name="staff_cc_validity_from[]"]').val()
                ||
                $tr.find('input[name^="staff_cc_validity_from["]').val()
                ||
                $tr.find(".staff_cc_validity_from").val()
                ||
                $tr.find(".cc_validity_from").val()
                ||
                "",

            // VALIDITY TO
            staff_cc_validity_to:
                $tr.find('input[name="staff_cc_validity_to[]"]').val()
                ||
                $tr.find('input[name^="staff_cc_validity_to["]').val()
                ||
                $tr.find(".staff_cc_validity_to").val()
                ||
                $tr.find(".cc_validity_to").val()
                ||
                "",

            // APP DOCUMENT
            app_doc:
                $tr.find('input[name="app_doc[]"]').val()
                ||
                $tr.find('input[name^="app_doc["]').val()
                ||
                "",

            // CONSENT DOCUMENT
            cons_doc:
                $tr.find('input[name="cons_doc[]"]').val()
                ||
                $tr.find('input[name^="cons_doc["]').val()
                ||
                "",

            // ROW INDEX
            row_index:
                $tr.attr("data-row-index")
                ||
                $tr.data("row-index")
                ||
                $tr.find('input[name="row_index[]"]').val()
                ||
                ""

        };


        // ADD RECORD
        qcStaffRecords.push(record);

    });


    // ==========================================================
    // MINIMUM ONE QC / QSC
    // ==========================================================

    if (qcStaffRecords.length === 0) {

        isValid = false;

        $("#qc-staff-table").addClass("qc-table-error");

        Swal.fire({
            icon: "warning",
            title: "Staff Details Required",
            text: "Please enter minimum one QC/QSC staff.",
            confirmButtonText: "OK",
            width: 450
        });

        $(".nav-item").each(function () {

            if ($(this).text().trim().includes("Staff & Bank Details")) {

                $(this).addClass("tab-error-bg");
                $(this).trigger("click");

                return false;
            }

        });

        return false;
    }


    // ==========================================================
    // QC/QSC EXISTS
    // ==========================================================

    $("#qc_staff_error_row").remove();

    $("#qc-staff-table").removeClass("qc-table-error");

    $(".nav-item").each(function () {

        if ($(this).text().trim().includes("Staff & Bank Details")) {

            $(this).removeClass("tab-error-bg");

            return false;
        }

    });


    // ==========================================================
    // STEP 1: VALIDATE REQUIRED CERTIFICATE VALUES
    // ==========================================================

    for (let i = 0; i < qcStaffRecords.length; i++) {

        let staff = qcStaffRecords[i];

        if (
            !staff.staff_cc_no ||
            !staff.staff_cc_first_issue ||
            !staff.staff_cc_validity_from ||
            !staff.staff_cc_validity_to
        ) {

            isValid = false;

            showQCStaffError(
                "Please provide all certificate details for QC/QSC staff at row " + (i + 1) + "."
            );

            $(".nav-item").each(function () {

                if ($(this).text().trim().includes("Staff & Bank Details")) {

                    $(this).addClass("tab-error-bg");
                    $(this).trigger("click");

                    return false;
                }

            });

            return false;
        }

    }


    // ==========================================================
    // STEP 2: CHECK APPLICANT AGE FOR ALL QC / QSC STAFF
    // ==========================================================

    try {

        $("#qc_staff_error_row").remove();

        // SEQUENTIAL CHECK - STOP IMMEDIATELY WHEN AGE >= 80

        for (let i = 0; i < qcStaffRecords.length; i++) {

            let staff = qcStaffRecords[i];

            console.log("Checking QC/QSC Staff Row:", i + 1);

            let response;

            try {

                response = await $.ajax({

                    url: BASE_URL + "/check-qc-staff-age",

                    type: "POST",

                    dataType: "json",

                    data: {

                        _token: $('meta[name="csrf-token"]').attr("content"),

                        staff_cc_no: staff.staff_cc_no,

                        staffqc_category: staff.staffqc_category

                    }

                });

            } catch (xhr) {

                isValid = false;

                let errorMessage =
                    xhr.responseJSON?.message ||
                    "Unable to verify applicant age for staff row " + (i + 1) + ".";

                showQCStaffError(errorMessage);

                $(".nav-item").each(function () {

                    if ($(this).text().trim().includes("Staff & Bank Details")) {

                        $(this).addClass("tab-error-bg");
                        $(this).trigger("click");

                        return false;
                    }

                });

                Swal.fire({
                    icon: "warning",
                    title: "Age Verification Failed",
                    text: errorMessage,
                    confirmButtonText: "OK"
                });

                // STOP COMPLETE FORM SUBMISSION
                return false;
            }


            // ==================================================
            // APPLICANT AGE 80 OR ABOVE
            // ==================================================

            if (response.status === true && response.eligible === false) {

                        isValid = false;

                        let errorMessage = response.message ||
                            "Applicant aged 80 or above is not eligible to apply.";

                        showQCStaffError(staff, errorMessage);

                          $(".nav-item").each(function () {

                                if ($(this).text().trim().includes("Staff & Bank Details")) {

                                    $(this).addClass("tab-error-bg");
                                    $(this).trigger("click");

                                    return false;
                                }

                            });

                        // Swal.fire({
                        //     icon: "warning",
                        //     title: "Age Validation Failed",
                        //     text: errorMessage,
                        //     confirmButtonText: "OK"
                        // });

                        return false;
                    }


            // INVALID SERVER RESPONSE
            if (response.status !== true || response.eligible !== true) {

                isValid = false;

                let errorMessage =
                    response.message ||
                    "Unable to verify applicant age for row " + (i + 1) + ".";

                showQCStaffError(errorMessage);

                Swal.fire({
                    icon: "warning",
                    title: "Age Verification Failed",
                    text: errorMessage,
                    confirmButtonText: "OK"
                });

                return false;
            }


            // SUCCESS
            console.log(
                "QC/QSC Staff Row:",
                i + 1,
                "Applicant Age:",
                response.age
            );

        }


        // ==========================================================
        // STEP 3: ALL QC/QSC STAFF ARE ELIGIBLE
        // ==========================================================

        console.log("All QC/QSC applicants are eligible.");

        $("#qc_staff_error_row").remove();

        $("#qc-staff-table").removeClass("qc-table-error");


        // ==========================================================
        // STEP 4: ADD QC RECORDS TO FORMDATA
        // ==========================================================

        formData.set(
            "qc_staff_records",
            JSON.stringify(qcStaffRecords)
        );

    }catch (error) {

        isValid = false;

        let errorMessage = "Unable to verify QC/QSC staff age. Please try again.";

        showQCStaffError(errorMessage);

        console.error("QC/QSC AGE CHECK ERROR:", error);

      

        return false;
    }


        // ======================================================
        // STAFF B VALIDATION - SECOND PRIORITY
        // FIRST 2 STAFF MUST BE CATEGORY B
        // ALL CERTIFICATE FIELDS ARE MANDATORY
        // ======================================================


        // ======================================================
        // MANDATORY STAFF VALIDATION
        // ======================================================

        let $mandatoryStaffRows =
            $("#staff-container tr.staff-fields");

        let mandatoryStaffRowCount =
            $mandatoryStaffRows.length;

        $("#staff-container .staff-validation-error").remove();

        let staffValidationPassed = true;


        // ======================================================
        // CHECK MINIMUM 2 STAFF
        // ======================================================

        if (mandatoryStaffRowCount < 2) {

            isValid = false;
            staffValidationPassed = false;

            Swal.fire({
                icon: "warning",
                title: "Staff Details Required",
                text: "Minimum 2 B staff members are mandatory.",
                confirmButtonText: "OK",
                width: 450
            });


            // Open Staff & Bank Details tab
            $(".nav-item").each(function () {

                if (
                    $(this)
                        .text()
                        .trim()
                        .includes("Staff & Bank Details")
                ) {

                    $(this).addClass("tab-error-bg");

                    $(this).trigger("click");

                    return false;
                }
            });


            $("#staff-container").after(

                '<span class="staff-validation-error error text-danger d-block">' +
                'Minimum 2 B staff members are mandatory.' +
                '</span>'
            );


            return;
        }


        // ======================================================
        // CLEAR PREVIOUS STAFF VALIDATION ERRORS
        // ======================================================

        $(".staff-validation-error").remove();


        // ======================================================
        // VALIDATE STAFF
        // ======================================================

        let staffValidationRequests = [];

        let staffBasicValidationPassed = true;


        // ======================================================
        // GLOBAL DUPLICATE CERTIFICATE NUMBER CHECK
        // B / C / QC / QSC
        // ======================================================

        let allStaffCCNumbers = {};


        // ======================================================
        // 1. COLLECT B / C CERTIFICATE NUMBERS
        // ======================================================

        $mandatoryStaffRows.each(function (index) {

            let $row = $(this);


            // ==================================================
            // CATEGORY
            // ==================================================

            let category = (
                $row.find(".staff_category").val() || ""
            ).trim().toUpperCase();


            // First 2 rows are mandatory B
            if (index < 2) {
                category = "B";
            }


            // ==================================================
            // OTHERS
            // No certificate number validation
            // ==================================================

            if (category === "OTHERS") {
                return;
            }


            // ==================================================
            // ONLY B / C
            // ==================================================

            if (category !== "B" && category !== "C") {
                return;
            }


            // ==================================================
            // CERTIFICATE NUMBER
            // ==================================================

            let ccNumber = (
                $row.find(".cc_number").val() || ""
            ).trim();


            // Empty value handled by normal required validation
            if (ccNumber === "") {
                return;
            }


            // Normalize for duplicate comparison
            let normalizedCC = ccNumber.toUpperCase();


            // ==================================================
            // CREATE ARRAY
            // ==================================================

            if (!allStaffCCNumbers[normalizedCC]) {
                allStaffCCNumbers[normalizedCC] = [];
            }


            // ==================================================
            // STORE B / C RECORD
            // ==================================================

            allStaffCCNumbers[normalizedCC].push({

                type: "mandatory",

                row: $row,

                category: category,

                ccNumber: ccNumber

            });

        });


        // ======================================================
        // 2. COLLECT QC / QSC CERTIFICATE NUMBERS
        // ======================================================

        $("#staffqc-records tr.staffqc-record").each(function (index) {

            let $tr = $(this);


            // ==================================================
            // CATEGORY
            // ==================================================

            let category =
                $tr.find('input[name="staffqc_category[]"]').val()
                ||
                $tr.find('input[name^="staffqc_category["]').val()
                ||
                $tr.find(".staffqc_category").val()
                ||
                $tr.find("td:eq(1)").text().trim()
                ||
                "";


            category = String(category)
                .trim()
                .toUpperCase();


            // ==================================================
            // ONLY QC / QSC
            // ==================================================

            if (category !== "QC" && category !== "QSC") {
                return;
            }


            // ==================================================
            // CERTIFICATE NUMBER
            // ==================================================

            // let ccNumber =
            //     $tr.find('input[name="staff_cc_no[]"]').val()
            //     ||
            //     $tr.find('input[name^="staff_cc_no["]').val()
            //     ||
            //     $tr.find(".staff_cc_no").val()
            //     ||
            //     $tr.find(".cc_number").val()
            //     ||
            //     $tr.find("td:eq(3)").text().trim()
            //     ||
            //     "";


            // ccNumber = String(ccNumber).trim();

            let ccNumber = String(
                $tr.find('input[name="staff_cc_no[]"]').first().val() ||
                $tr.find(".staff_cc_no").val() ||
                $tr.find(".cc_number").val() ||
                $tr.find("td:eq(2)").text().trim() ||
                ""
            ).trim();


            // Empty value
            if (ccNumber === "") {
                return;
            }


            // Normalize for duplicate comparison
            let normalizedCC = ccNumber.toUpperCase();


            // ==================================================
            // CREATE ARRAY
            // ==================================================

            if (!allStaffCCNumbers[normalizedCC]) {
                allStaffCCNumbers[normalizedCC] = [];
            }


            // ==================================================
            // STORE QC / QSC RECORD
            // ==================================================

            allStaffCCNumbers[normalizedCC].push({

                type: "qc",

                row: $tr,

                category: category,

                ccNumber: ccNumber

            });

        });


        // ======================================================
        // 3. CHECK DUPLICATE CERTIFICATE NUMBERS
        // ======================================================

        let duplicateStaffCCFound = false;


        Object.keys(allStaffCCNumbers).forEach(function (normalizedCC) {

            let records =
                allStaffCCNumbers[normalizedCC];


            // ==================================================
            // MORE THAN ONE = DUPLICATE
            // ==================================================

            if (records.length > 1) {

                duplicateStaffCCFound = true;


                // ==================================================
                // SHOW ERROR IN EVERY DUPLICATE RECORD
                // ==================================================

                records.forEach(function (record) {

                    let $row = record.row;


                    // ==================================================
                    // NORMAL B / C STAFF
                    // ==================================================

                    if (record.type === "mandatory") {

                        $row
                            .find(".duplicate-cc-error")
                            .remove();


                        let $ccField =
                            $row.find(".cc_number").first();


                        if ($ccField.length) {

                            $ccField.after(

                                '<span class="duplicate-cc-error staff-validation-error error text-danger d-block">' +
                                'Duplicate Certificate Number. This certificate number is already used in another staff row.' +
                                '</span>'

                            );

                        }

                    }


                    // ==================================================
                    // QC / QSC STAFF
                    // ==================================================

                    if (record.type === "qc") {

                        $row
                            .find(".duplicate-cc-error")
                            .remove();


                        let $ccField =
                            $row.find(
                                'input[name="staff_cc_no[]"],' +
                                'input[name^="staff_cc_no["],' +
                                '.staff_cc_no,' +
                                '.cc_number'
                            ).first();


                        if ($ccField.length) {

                            $ccField.after(

                                '<span class="duplicate-cc-error staff-validation-error error text-danger d-block">' +
                                'Duplicate Certificate Number. This certificate number is already used in another staff row.' +
                                '</span>'

                            );

                        } else {

                            // Fallback if certificate number is table text

                            $row
                                .find("td:eq(3)")
                                .append(

                                    '<span class="duplicate-cc-error staff-validation-error error text-danger d-block">' +
                                    'Duplicate Certificate Number. This certificate number is already used in another staff row.' +
                                    '</span>'

                                );

                        }

                    }

                });

            }

        });


        // ======================================================
        // DUPLICATE CERTIFICATE VALIDATION FAILED
        // ======================================================

        if (duplicateStaffCCFound) {

            isValid = false;

            staffBasicValidationPassed = false;


            Swal.fire({
                icon: "warning",
                title: "Duplicate Certificate Number",
                text: "The same certificate number cannot be used for multiple staff members.",
                confirmButtonText: "OK",
                width: 500
            });


            // ==================================================
            // OPEN STAFF & BANK DETAILS TAB
            // ==================================================

            $(".nav-item").each(function () {

                if (
                    $(this)
                        .text()
                        .trim()
                        .includes("Staff & Bank Details")
                ) {

                    $(this).addClass("tab-error-bg");

                    $(this).trigger("click");

                    return false;
                }

            });


            // ==================================================
            // SCROLL TO STAFF TABLE
            // ==================================================

            setTimeout(function () {

                if ($("#staff-table").length) {

                    $("#staff-table")[0].scrollIntoView({

                        behavior: "smooth",

                        block: "center"

                    });

                }

            }, 300);


            // VERY IMPORTANT
            return;
        }


        // ======================================================
        // VALIDATE ALL STAFF ROWS
        // B + C = CERTIFICATE VALIDATION
        // OTHERS = SKIP CERTIFICATE VALIDATION
        // ======================================================

        $mandatoryStaffRows.each(function (index) {

            let $row = $(this);


            // ==================================================
            // CATEGORY
            // ==================================================

            let category =
                ($row.find(".staff_category").val() || "")
                    .trim();


            // First 2 rows are mandatory B
            if (index < 2) {
                category = "B";
            }


            // ==================================================
            // OTHERS
            // No certificate validation required
            // ==================================================

            if (category === "OTHERS") {

                return;
            }


            // ==================================================
            // ONLY B AND C REQUIRE CERTIFICATE DETAILS
            // ==================================================

            if (
                category !== "B" &&
                category !== "C"
            ) {

                staffBasicValidationPassed = false;


                $row.find(".staff_category").after(

                    '<span class="staff-validation-error error text-danger d-block">' +
                    'Please select a valid staff category.' +
                    '</span>'

                );


                return;
            }


            // ==================================================
            // CERTIFICATE NUMBER
            // ==================================================

            let ccNumber =
                ($row.find(".cc_number").val() || "")
                    .trim();


            // ==================================================
            // CERTIFICATE HOLDER NAME
            // ==================================================

            let ccName =
                (
                    $row.find(
                        ".certificate_holder_name_others"
                    ).val() || ""
                ).trim();


            // ==================================================
            // FIRST ISSUE
            // ==================================================

            let firstIssue =
                (
                    $row.find(".cc_firstissue").val() || ""
                ).trim();


            // ==================================================
            // VALIDITY FROM
            // ==================================================

            let validityFrom =
                (
                    $row.find(".cc_validity_from").val() || ""
                ).trim();


            // ==================================================
            // VALIDITY TO
            // ==================================================

            let validityTo =
                (
                    $row.find(".cc_validity_to").val() || ""
                ).trim();



            // ==================================================
            // CERTIFICATE NUMBER REQUIRED
            // ==================================================

            if (ccNumber === "") {

                staffBasicValidationPassed = false;


                $row.find(".cc_number").after(

                    '<span class="staff-validation-error error text-danger d-block">' +
                    'Certificate Number is required.' +
                    '</span>'

                );


                return;
            }


            // ==================================================
            // FIRST ISSUE REQUIRED
            // ==================================================

            if (firstIssue === "") {

                staffBasicValidationPassed = false;


                $row.find(".cc_firstissue").after(

                    '<span class="staff-validation-error error text-danger d-block">' +
                    'Certificate First Issue is required.' +
                    '</span>'

                );


                return;
            }


            // ==================================================
            // VALIDITY FROM REQUIRED
            // ==================================================

            if (validityFrom === "") {

                staffBasicValidationPassed = false;


                $row.find(".cc_validity_from").after(

                    '<span class="staff-validation-error error text-danger d-block">' +
                    'Certificate Validity From is required.' +
                    '</span>'

                );


                return;
            }


            // ==================================================
            // VALIDITY TO REQUIRED
            // ==================================================

            if (validityTo === "") {

                staffBasicValidationPassed = false;


                $row.find(".cc_validity_to").after(

                    '<span class="staff-validation-error error text-danger d-block">' +
                    'Certificate Validity To is required.' +
                    '</span>'

                );


                return;
            }


            let holderName = (
                $row.find(".certificate_holder_name_others").val() || ""
            ).trim();

            let $holderColumn = $row.find(".certificate-holder-column");
            let $verifyButton = $row.find(".verify-otherstaff");

            // If the holder name is already displayed, remove the error
            let displayedHolderName = (
                $row.find(".certificate-holder").text() || ""
            ).trim();

            if (holderName !== "" || displayedHolderName !== "") {
                $holderColumn.find(".holder-name-error").remove();
                $verifyButton.removeClass("btn-danger");
            } else {
                $holderColumn.find(".holder-name-error").remove();

                staffBasicValidationPassed = false;

                $holderColumn.append(
                    '<span class="holder-name-error text-danger d-block mt-1">' +
                    'Certificate holder name is missing. Please verify first.' +
                    '</span>'
                );

                $verifyButton.addClass("btn-danger");

                return;
            }

            $holderColumn.find(".holder-name-error").remove();
            $verifyButton.removeClass("btn-danger");

            // Holder name exists: remove Verify button highlight
            $verifyButton.removeClass("btn-danger");


            // ==================================================
            // SEND B / C CERTIFICATE TO CONTROLLER
            // ==================================================

            let request = validateStaffCertificate(

                category,

                ccNumber,

                firstIssue,

                validityFrom,

                validityTo,
                license_number,
                appl_type

            ).then(function (response) {

                // ==================================================
                // CERTIFICATE VALIDATION FAILED
                // ==================================================

                if (response.status !== true) {

                    staffValidationPassed = false;


                    $row.find(".cc_number").after(

                        '<span class="staff-validation-error error text-danger d-block">' +
                        (
                            response.message ||
                            "Certificate validation failed."
                        ) +
                        '</span>'

                    );


                    return false;
                }


                // /check-cc-certificate confirms the certificate only.
                // It does not return a holder name, so keep the name
                // already set by Verify.
                let returnedHolderName = (
                    response.certificate_holder_name_others || ""
                ).trim();

                if (returnedHolderName !== "") {

                    $row.find(".certificate-holder")

                        .text(returnedHolderName)

                        .removeClass("text-danger")

                        .addClass("text-success");


                    $row.find(".certificate_holder_name_others")
                        .val(returnedHolderName);

                }
                return true;
            }).catch(function (xhr) {


                staffValidationPassed = false;


                $row.find(".cc_number").after(

                    '<span class="staff-validation-error error text-danger d-block">' +
                    'Unable to verify certificate. Please try again.' +
                    '</span>'

                );


                return false;

            });


            staffValidationRequests.push(request);

        });

        // ======================================================
        // BASIC VALIDATION FAILED
        // ======================================================

        if (!staffBasicValidationPassed) {

            isValid = false;

            Swal.fire({

                icon: "warning",

                title: "Staff Details Incomplete",

                text: "Please complete all mandatory staff certificate details.",

                confirmButtonText: "OK",

                width: 500

            });


            $(".nav-item").each(function () {

                if (
                    $(this)
                        .text()
                        .trim()
                        .includes("Staff & Bank Details")
                ) {

                    $(this).addClass("tab-error-bg");

                    $(this).trigger("click");

                    return false;
                }

            });


            setTimeout(function () {

                if ($("#staff-table").length) {

                    $("#staff-table")[0].scrollIntoView({

                        behavior: "smooth",

                        block: "center"

                    });

                }

            }, 300);


            return;
        }


        // ======================================================
        // WAIT FOR ALL B + C CERTIFICATE CHECKS
        // ======================================================

        let results = await Promise.all(
            staffValidationRequests
        );


        // ======================================================
        // CHECK ALL CERTIFICATES
        // ======================================================

        let allCertificatesValid =
            results.every(function (result) {

                return result === true;

            });


        // ======================================================
        // CERTIFICATE VALIDATION FAILED
        // ======================================================

        if (!allCertificatesValid) {

            isValid = false;



            Swal.fire({

                icon: "warning",

                title: "Invalid Staff Certificate",

                text: "Please correct the invalid B/C staff certificate details.",

                confirmButtonText: "OK",

                width: 500

            });


            $(".nav-item").each(function () {

                if (
                    $(this)
                        .text()
                        .trim()
                        .includes("Staff & Bank Details")
                ) {

                    $(this).addClass("tab-error-bg");

                    $(this).trigger("click");

                    return false;
                }

            });


            setTimeout(function () {

                if ($("#staff-table").length) {

                    $("#staff-table")[0].scrollIntoView({

                        behavior: "smooth",

                        block: "center"

                    });

                }

            }, 300);


            // VERY IMPORTANT
            return false;
        }
        // ======================================================
        // CLEAR STAFF ERRORS WHEN USER CHANGES/ENTERS DATA
        // ======================================================

        $(document).on("input change", "#staff-container .cc_number", function () {

            $(this)
                .siblings(".staff-validation-error")
                .remove();

        });

        $(document).on("input change", "#staff-container .cc_firstissue", function () {

            $(this)
                .siblings(".staff-validation-error")
                .remove();

        });

        $(document).on("input change", "#staff-container .cc_validity_from", function () {

            $(this)
                .siblings(".staff-validation-error")
                .remove();

        });

        $(document).on("input change", "#staff-container .cc_validity_to", function () {

            $(this)
                .siblings(".staff-validation-error")
                .remove();

        });

        $(document).on("change", "#staff-container .staff_category", function () {

            $(this)
                .siblings(".staff-validation-error")
                .remove();

        });
        // ---------------- 7 Bank------------------------

        let bankAddress = $("textarea[name='bank_address']").val().trim();
        let bankAmount = $("#bank_amount").val().trim();
        let bankValidity = $("input[name='bank_validity']").val().trim();


        function checkBankValidity(bankValidityValue) {
            // alert(bankValidityValue);
            let isValid = true;

            $.ajax({
                url: BASE_URL + "/checkBankValidity",
                type: "POST",
                async: false,
                data: {
                    _token: $('meta[name="csrf-token"]').attr("content"),
                    bank_validity: bankValidityValue,
                    appl_type: appl_type,
                    old_application: old_application
                },
                success: function (res) {
                    if (res.status === "invalid_bank") {
                        $("#bank_validity_error").text(res.msg);
                        isValid = false;
                    } else {
                        $("#bank_validity_error").text("");
                    }
                },
            });

            return isValid;
        }


        if (
            bankValidity === "" ||
            bankAmount === "" ||
            Number(bankAmount) <= 10 ||
            bankAddress === ""
        ) {

            if (bankValidity === "") {
                $("#bank_validity_error").text("Validity period is required.");
            }

            if (bankAmount === "") {
                $("#bank_amount_error").text("Amount is required.");
            } else if (Number(bankAmount) <= 10) {
                $("#bank_amount_error").text("Amount must be greater than 10.");
            }

            if (bankAddress === "") {
                $("#bank_address_error").text("Bank name and address is required.");
            }

            $(".nav-item").each(function () {
                if ($(this).text().trim() === "Staff & Bank Details") {
                    $(this).addClass("tab-error-bg");
                    $(this).trigger("click");
                }
            });

            const ownershipNotice = document.querySelector(".text-red");

            if (ownershipNotice) {
                ownershipNotice.style.color = "red";
                ownershipNotice.style.fontWeight = "bold";
                ownershipNotice.scrollIntoView({
                    behavior: "smooth",
                    block: "center",
                });
            }

            isValid = false;
            return;
        }

        let hasUploadedFile = $("#bank_doc_section .file-link a").length > 0;

        if (!hasUploadedFile) {


            $("#bank_doc_error").text("Bank Solvency Document must be uploaded.");

            $(".nav-item").each(function () {
                if ($(this).text().trim() === "Staff & Bank Details") {
                    $(this).addClass("tab-error-bg");
                    $(this).trigger("click");
                }
            });

            document.getElementById("bank_doc_input").scrollIntoView({
                behavior: "smooth",
                block: "center",
            });

            return;
            isValid = false;
        }

        // if (bankAmount === "") {
        //     $("#bank_amount_error").text("Amount is required.");
        //     isValid = false;
        // }

        // Clear bank_address error on typing
        $("textarea[name='bank_address']").on("keyup", function () {
            if ($(this).val().trim() !== "") {
                $("#bank_address_error").text("");
            }
        });

        // Clear bank_validity error on typing
        $("input[name='bank_validity']").on("keyup change", function () {
            if ($(this).val().trim() !== "") {
                $("#bank_validity_error").text("");
            }
        });

        // Clear bank_amount error on typing
        $("#bank_amount").on("keyup change", function () {
            if ($(this).val().trim() !== "") {
                $("#bank_amount_error").text("");
            }
        });

        // =====================================================
        // 8. SIGNATORY
        // =====================================================
        // AUTHORITY / SIGNATORY VALIDATION
        // =====================================================

        $("#authority-names-table .authority-field-error").remove();

        let authorityRows = $("#authority-names-table tbody tr");

        authorityRows.each(function (index) {

            let row = $(this);

            let nameInput = row.find(
                "input[name='name_of_authorised_to_sign[]']"
            );

            let ageInput = row.find(
                "input[name='age_of_authorised_to_sign[]']"
            );

            let qualificationInput = row.find(
                "input[name='qualification_of_authorised_to_sign[]']"
            );

            let designationInput = row.find(
                "input[name='designation_of_authorised_to_sign[]']"
            );

            let specimenInput = row.find(
                "input[name='specimen_sign[]'], input[name='specimen_sign']"
            );

            let name = nameInput.val()
                ? nameInput.val().trim()
                : "";

            // =================================================
            // Only validate the row if NAME is entered
            // =================================================

            if (name !== "") {

                let age = ageInput.val()
                    ? ageInput.val().trim()
                    : "";

                let qualification = qualificationInput.val()
                    ? qualificationInput.val().trim()
                    : "";

                let designation = designationInput.val()
                    ? designationInput.val().trim()
                    : "";

                // =================================================
                // NAME
                // =================================================

                if (name === "") {

                    nameInput.after(
                        '<span class="text-danger authority-field-error">' +
                        'Name of authorised signatory is required.' +
                        '</span>'
                    );

                    isValid = false;
                }

                // =================================================
                // AGE
                // =================================================

                if (age === "") {

                    ageInput.after(
                        '<span class="text-danger authority-field-error">' +
                        'Age of authorised signatory is required.' +
                        '</span>'
                    );

                    isValid = false;

                } else if (parseInt(age) < 15 || parseInt(age) > 70) {

                    ageInput.after(
                        '<span class="text-danger authority-field-error">' +
                        'Age must be between 15 and 70.' +
                        '</span>'
                    );

                    isValid = false;
                }

                // =================================================
                // QUALIFICATION
                // =================================================

                if (qualification === "") {

                    qualificationInput.after(
                        '<span class="text-danger authority-field-error">' +
                        'Qualification is required.' +
                        '</span>'
                    );

                    isValid = false;
                }

                // =================================================
                // DESIGNATION
                // =================================================

                if (designation === "") {

                    designationInput.after(
                        '<span class="text-danger authority-field-error">' +
                        'Designation is required.' +
                        '</span>'
                    );

                    isValid = false;
                }

                // =================================================
                // SPECIMEN SIGNATURE UPLOAD
                // =================================================

                let hasSpecimenFile = row.find(
                    ".file-link a"
                ).length > 0;

                if (!hasSpecimenFile) {

                    // Prevent duplicate error
                    row.find(".specimen-sign-error").remove();

                    specimenInput.after(
                        '<span class="text-danger authority-field-error specimen-sign-error">' +
                        'Specimen signature must be uploaded.' +
                        '</span>'
                    );

                    isValid = false;
                }
            }
        });


        // =====================================================
        // IF AUTHORITY / SIGNATORY VALIDATION FAILED
        // =====================================================

        if (!isValid) {

            $(".nav-item").each(function () {

                if ($(this).text().trim() === "Staff & Bank Details") {

                    $(this).addClass("tab-error-bg");
                    $(this).trigger("click");
                }
            });

            const authorityError = document.querySelector(
                "#authority-names-table .authority-field-error"
            );

            if (authorityError) {

                authorityError.scrollIntoView({
                    behavior: "smooth",
                    block: "center"
                });
            }

            return;
        }


        // -----------------Address proof------------------------------

        let addressValid = true;

        // 1️⃣ Type Validation
        let typeDoc = $("#type_doc").val();

        if (!typeDoc) {
            $("#type_error").text("Please select Address Proof Type");
            addressValid = false;
        } else {
            $("#type_error").text("");
        }

        // 2️⃣ Address Proof Number Validation
        let proofNo = $("#addressproofno").val().trim();

        if (proofNo === "") {
            $("#addressproofno_error").text("Address Proof Number is required");
            addressValid = false;
        } else {
            $("#addressproofno_error").text("");
        }

        // 3️⃣ File Validation (Uploaded OR Present)
        let hasAddressFile =
            $("#address_proof .file-link:not(.d-none) a").length > 0;

        if (!hasAddressFile) {
            $("#gst_doc_error").text("Address Proof Document must be uploaded");
            addressValid = false;
        } else {
            $("#gst_doc_error").text("");
        }

        // ❌ IF INVALID
        if (!addressValid) {

            $(".nav-item").each(function () {
                if ($(this).text().trim() === "Staff & Bank Details") {
                    $(this).addClass("tab-error-bg");
                    $(this).trigger("click");
                }
            });

            document.getElementById("address_proof").scrollIntoView({
                behavior: "smooth",
                block: "center",
            });

            return false;
        }

        // Clear type error
        $(document).on("change", "#type_doc", function () {
            if ($(this).val()) {
                $("#type_error").text("");
            }
        });

        // Clear number error
        $(document).on("keyup", "#addressproofno", function () {
            if ($(this).val().trim() !== "") {
                $("#addressproofno_error").text("");
            }
        });

        // Declaration Checkboxes
        const declaration1Checked = $("#declarationCheckbox").is(":checked");
        const declaration2Checked = $("#declarationCheckbox1").is(":checked");

        if (!declaration1Checked) {
            $("#declaration3_error").text(
                "⚠ Please check this declaration before proceeding.",
            );
            isValid = false;
        }

        if (!declaration2Checked) {
            $("#declaration4_error").text(
                "⚠ Please check this declaration before proceeding.",
            );
            isValid = false;
        }

        // Clear errors on change
        $("#declarationCheckbox").on("change", function () {
            if ($(this).is(":checked")) {
                $("#declaration3_error").text("");
            }
        });

        $("#declarationCheckbox1").on("change", function () {
            if ($(this).is(":checked")) {
                $("#declaration4_error").text("");
            }
        });



        // let bankValidity = $("input[name='bank_validity']").val().trim();
        if (!checkBankValidity(bankValidity)) {

            $(".nav-item").each(function () {
                if ($(this).text().trim() === "Staff & Bank Details") {
                    $(this).addClass("tab-error-bg");
                    $(this).trigger("click");
                }
            });

            // Don't overwrite the Laravel error message here.

            const bankValidityInput = $("input[name='bank_validity']")[0];

            if (bankValidityInput) {
                bankValidityInput.scrollIntoView({
                    behavior: "smooth",
                    block: "center",
                });

                bankValidityInput.focus();
            }

            return false;
        }



        // --------------------equipment data--------------------
        let equipmentValid = true;

        $(".equipment-row").each(function () {
            let row = $(this);

            let serial = row.find('input[name="serial_no[]"]');
            let model = row.find('input[name="model[]"]');
            let date = row.find('input[name="date_of_test[]"]');

            let testFile = row.find('input[name^="instrument_test_report"]')[0];
            let purchaseFile = row.find(
                'input[name^="instrument_purchase_report"]',
            )[0];

            let presentTest = row.find(".present-test-file").length;
            let presentPurchase = row.find(".present-purchase-file").length;

            // SERIAL
            if (serial.val().trim() === "") {
                row.find(".serial_error").text("Serial Number required");
                equipmentValid = false;
            } else {
                row.find(".serial_error").text("");
            }


            // DATE
            if (date.val().trim() === "") {
                row.find(".date_error").text("Date of Test required");
                equipmentValid = false;
            } else {
                row.find(".date_error").text("");
            }

            // Check if link exists below input
            // TEST
            let testCell = row.find('input[name^="instrument_test_report"]').closest("td");
            let hasTestFile = testFile.files.length > 0 || testCell.find(".uploaded-file, .file-link").length > 0;

            // PURCHASE
            let purchaseCell = row.find('input[name^="instrument_purchase_report"]').closest("td");
            let hasPurchaseFile = purchaseFile.files.length > 0 || purchaseCell.find(".uploaded-file, .file-link").length > 0;

            if (!hasTestFile) {
                row.find(".instrument_test_report_error").text("Upload Test Report");
                equipmentValid = false;
            } else {
                row.find(".instrument_test_report_error").text("");
            }

            if (!hasPurchaseFile) {
                row.find(".instrument_purchase_report_error").text("Upload Purchase Report");
                equipmentValid = false;
            } else {
                row.find(".instrument_purchase_report_error").text("");
            }


        });

        // -----------------remove errors----------------
        $(document).on("keyup change", 'input[name="serial_no[]"]', function () {
            if ($(this).val().trim() !== "") {
                $(this).closest("tr").find(".serial_error").text("");
            }
        });

        $(document).on("change", 'input[name="date_of_test[]"]', function () {
            if ($(this).val().trim() !== "") {
                $(this).closest("tr").find(".date_error").text("");
            }
        });

        $(document).on(
            "change",
            'input[name^="instrument_test_report"]',
            function () {
                if (this.files.length > 0) {
                    $(this)
                        .closest("tr")
                        .find(".instrument_test_report_error")
                        .text("");
                }
            },
        );

        $(document).on(
            "change",
            'input[name^="instrument_purchase_report"]',
            function () {
                if (this.files.length > 0) {
                    $(this)
                        .closest("tr")
                        .find(".instrument_purchase_report_error")
                        .text("");
                }
            },
        );

        if (!equipmentValid) {
            Swal.fire({
                icon: "warning",
                width: 450,
                title: "Incomplete Equipment Details",
                text: "All equipment fields and documents are mandatory.",
                confirmButtonText: "OK",
            });

            // Auto open Equipment tab
            $(".nav-item").each(function () {
                if ($(this).text().trim() === "Equipment / Instruments List") {
                    $(this).addClass("tab-error-bg");
                    $(this).trigger("click");
                }
            });

            return false;
        }

        // -------------------------------------

        if (isValid) {
            checkvaliditydatesformA(formData);
        }

    });


    function validateStaffCertificate(
        staffCategory,
        certificateNo,
        firstIssue,
        validityFrom,
        validityTo,
        license_number,
        appl_type
    ) {

        return $.ajax({

            url: BASE_URL + "/check-cc-certificate",

            type: "POST",

            dataType: "json",

            data: {

                _token: $('meta[name="csrf-token"]').attr("content"),

                staffcategory: staffCategory,

                certificate_no: certificateNo,

                dateof_issue: firstIssue,

                valid_from: validityFrom,

                valid_to: validityTo,

                license_number: license_number,

                appl_type: appl_type,



            }

        });
    }


    function checkvaliditydatesformA(formData, actionType = "") {
        let firstCertNo = $("input[name='cc_number[]']").eq(0).val()?.trim();
        let firstCertValidity = $("input[name='cc_validity[]']")
            .eq(0)
            .val()
            ?.trim();
        let bankValidity = $("input[name='bank_validity']").val()?.trim();
        let appl_type = $("input[name='appl_type']").val()?.trim();
        let form_name = $("input[name='form_name']").val()?.trim();

        // If missing data → skip DB check
        if (!firstCertNo || !firstCertValidity || !bankValidity) {
            formData.append("check_value", "NO");
            showDeclarationPopupformA(formData);
            return;
        }

        $.ajax({
            url: BASE_URL + "/check_ealicence_validity",
            type: "POST",
            headers: {
                "X-CSRF-TOKEN": $('meta[name="csrf-token"]').attr("content"),
            },
            data: {
                firstCertNo: firstCertNo,
                qc_validity_date: firstCertValidity,
                bank_validity: bankValidity,
                appl_type: appl_type,
                form_name: form_name,
            },
            success: function (res) {
                // ⚠️ INVALID FROM DB
                if (res.status === "INVALID") {
                    let msgHtml = `
                     <hr>
                    <div style="text-align:left;font-size:15px;">
                        <p>QC Certificate No:<b> ${firstCertNo} </b> Validity:<b> ${formatDDMMYYYY(firstCertValidity)} </b></p>

                        <p>Bank Solvency Validity:<b> ${formatDDMMYYYY(bankValidity)} </b></p>
                        <hr>
                        <h6 style="font-weight:bold;line-height:30px;text-align:center;color:red;">
                            ${res.message} (${formatDDMMYYYY(res.licence_validitydate)})<br>
                           Hence, Licence will be issued up to the expiry date (${formatDDMMYYYY(res.renewal_period)}) <br>
                            Confirm to proceed?
                        </h6>
                    </div>
                `;

                    Swal.fire({
                        title: "Important Notice",
                        width: 750,
                        html: msgHtml,
                        showCancelButton: true,
                        confirmButtonText: "OK",
                        cancelButtonText: "Cancel",
                        confirmButtonColor: "#0d6efd", // Bootstrap primary blue
                        cancelButtonColor: "red",
                        allowOutsideClick: false,
                    }).then((result) => {
                        if (result.isConfirmed) {
                            formData.append("check_value", "YES");
                            showDeclarationPopupformA(formData);
                        } else {
                            formData.append("check_value", "NO");
                            actionType = "draft";
                            submitFormAFinal(formData, actionType);
                        }
                    });
                } else {
                    // ✅ VALID
                    formData.append("check_value", "NO");
                    showDeclarationPopupformA(formData);
                }
            },
            error: function () {
                Swal.fire("Error", "Validity check failed", "error");
            },
        });
    }

    function storeValidityCheck(checkValue) {
        $.ajax({
            url: "/storevaliditycheck_cl",
            type: "POST",
            data: {
                check_value: checkValue,
                application_id: $("input[name='application_id']").val(),
                form_name: "FORM_A",
                license_name: "CL",
                _token: $('meta[name="csrf-token"]').attr("content"),
            },
        });
    }

    function formatDDMMYYYY(dateStr) {
        if (!dateStr) return "";
        const d = new Date(dateStr);
        const day = String(d.getDate()).padStart(2, "0");
        const month = String(d.getMonth() + 1).padStart(2, "0");
        const year = d.getFullYear();
        return `${day}-${month}-${year}`;
    }


    function showDeclarationPopupformA(formData) {
        // alert(formData.check_value);
        let license_name = formData.get("license_name");
        let appl_type = formData.get("appl_type");

        let issued_licence = $("#license_number").val();
        if (!issued_licence || issued_licence.trim() === "") {
            issued_licence = "0";
        }


        $.ajax({
            url: BASE_URL + "/licences/getPaymentDetails",
            method: "POST",
            data: {
                licence_code: license_name,
                appl_type: appl_type,
                issued_licence: issued_licence,
                _token: $('meta[name="csrf-token"]').attr("content"),
            },
            success: function (response) {
                if (!response || !response.fees_details) {
                    Swal.fire({
                        icon: "error",
                        title: "Error",
                        text: "Fees details not found!",
                    });
                    return;
                }
                // Store fees values in formData
                formData.set("total_fees", response.fees_details.total_fees);
                formData.set("basic_fees", response.fees_details.basic_fees);
                formData.set("lateFees", response.fees_details.lateFees);
                formData.set("late_months", response.fees_details.late_months);
                formData.set("dbNow", response.fees_details.dbNow || "");
                formData.set("licenseName", response.licenseName);
                formData.set("qcfee", response.fees_details.qcfee);

                // Get fee details
                let fees_start_date = response.fees_start_date;
                let basic_fees = response.fees_details.basic_fees;

                // alert(basic_fees);
                let certificate_name = response.licenseName;

                if (fees_start_date) {
                    let parts = fees_start_date.split("-"); // ["2025","01","27"]
                    fees_start_date = `${parts[2]}-${parts[1]}-${parts[0]}`; // DD-MM-YYYY
                }

                submitFormAFinal(formData, "submit");



            },

            error: function () {
                Swal.fire({
                    icon: "error",
                    title: "Error",
                    text: "Unable to load instructions. Please try again.",
                });
            },
        });
    }

    function submitFormAFinal(formData, actionType) {
        if (!formData.has("check_value")) {
            formData.append("check_value", "NO");
        }

        formData.append("form_action", actionType);

        // formData.append("form_action", actionType);

        let applType = $("#appl_type").val()?.trim();
        let postUrl =
            applType === "R"
                ? BASE_URL + "/forma/storerenewal"
                : BASE_URL + "/forma/store";
        //  let amount = formData.get("fees") || 0;
        let qcfee = parseFloat(formData.get("qcfee")) || 0;
        let totalfee = formData.get("total_fees") || 0;

        let amount = totalfee + qcfee;

        // alert(amount);

        $.ajax({
            url: postUrl,
            type: "POST",
            data: formData,
            contentType: false,
            processData: false,
            headers: {
                "X-CSRF-TOKEN": $('meta[name="csrf-token"]').attr("content"),
            },
            beforeSend: function () {
                $(".save-draft, .submit-payment").prop("disabled", true);
            },
            success: function (response) {

                const loginId = response.login_id;
                const transactionId = response.transaction_id || "TXN123456";

                const application_id = response.login_id;

                const transactionDate = new Date().toLocaleDateString("en-GB");
                const applicantName = $("#applicant_name").val() || "Applicant";

                const licence_name = $("#license_name").val();
                // const qcfees = parseFloat(response.qcfees) || 0;

                let form_type = $("#appl_type").val();

                if (form_type === "R") {
                    form_type = "Renewal Application";
                } else {
                    form_type = "New Application";
                }

                let appl_type = $("#appl_type").val();

                let basic_fees = formData.get("basic_fees") || 0;

                // alert(basic_fees);
                

                let lateFees_amt = formData.get("lateFees") || 0;
                let lateMonths = formData.get("late_months") || 0;

                let lateFees = lateFees_amt * lateMonths;

                // alert(lateFees);

                let dbNow = response.dbNow || "";



                const qcfees = parseFloat(response.qcfees) || 0;
                const totalfee = parseFloat(formData.get("total_fees")) || 0;

                const amount = totalfee + qcfees;

                // alert(qcfees);


                let licenseName = formData.get("license_name");

                // for (const [key, value] of formData.entries()) {
                //     console.log(key, value);
                // }
                // return false;

                const formName = $("#form_name").val();

                let lateFeeRow = "";
                if (lateFees > 0) {
                    lateFeeRow = `
                 <tr>
                    <th style="text-align: left; padding: 6px 10px; color: #555;">Late Fees (${lateMonths} Months x ${lateFees_amt})</th>
                    <td style="text-align: right; padding: 6px 10px; font-weight: bold; color: #0d6efd;">Rs. ${lateFees} </td>
                </tr>
                            `;
                }

                if (applType === "D") {

                    if (actionType === "draft") {
                        Swal.fire({
                            width: 450,
                            title: "Draft Saved!",
                            html: `Your Application ID is <strong>${loginId}</strong>`,
                            icon: "success",
                        }).then(() => {
                            window.location.href = BASE_URL + "/dashboard";
                        });
                    } else {




                        if (response.smsMessage) {
                            showOtpToast(response.smsMessage);
                        }

                        // Fill success modal
                        $("#ps_applicantName").text(applicantName);
                        $("#ps_applicationId").text(loginId);
                        $("#ps_licenceName").text(licence_name);
                        $("#ps_transactionId").text("-");
                        $("#ps_transactionDate").text(transactionDate);
                        $("#ps_amount").text("0");


                        // alert(loginId);
                        historystoreAdig(loginId);

                        // Store application details if needed
                        window.paymentAppId = loginId;
                        window.paymentFormType = form_type;
                        window.licenseName = licence_name;
                        window.formName = $("#form_name").val();

                        // Show success modal
                        $("#paymentSuccessModalcontractor").modal({
                            backdrop: "static",
                            keyboard: false
                        });

                        $("#paymentSuccessModalcontractor").modal("show");

                        $(".save-draft, .submit-payment").prop("disabled", false);

                        return;
                    }
                }


                if (actionType === "draft") {
                    Swal.fire({
                        width: 450,
                        title: "Draft Saved!",
                        html: `Your Application ID is <strong>${loginId}</strong>`,
                        icon: "success",
                    }).then(() => {
                        window.location.href = BASE_URL + "/dashboard";
                    });
                } else {

                    if (parseFloat(qcfees) === 0) {
                        // QC fee is 0 → directly show payment success
                        if (response.smsMessage) {
                            showOtpToast(response.smsMessage);
                        }

                        // alert(qcfees);

                   showPaymentInitiationPopupformA(
                            application_id,
                            loginId,
                            transactionId,
                            transactionDate,
                            licence_name,
                            form_type,
                            basic_fees,
                            lateFees,
                            lateFeeRow,
                            applicantName,
                            amount,
                            dbNow,
                            qcfees,
                            licenseName,
                            formName,
                            lateMonths,
                            appl_type,
                        );



                    } else {
                        showPaymentInitiationPopupformA(
                            application_id,
                            loginId,
                            transactionId,
                            transactionDate,
                            licence_name,
                            form_type,
                            basic_fees,
                            lateFees,
                            lateFeeRow,
                            applicantName,
                            amount,
                            dbNow,
                            qcfees,
                            licenseName,
                            formName,
                            lateMonths,
                            appl_type,
                        );
                    }
                }

                $(".save-draft, .submit-payment").prop("disabled", false);
            },

            error: function (xhr) {
                $(".save-draft, .submit-payment").prop("disabled", false);
                if (xhr.status === 422) {
                    let errors = xhr.responseJSON.errors;
                    $.each(errors, function (field, message) {
                        $(`#${field}_error`).text(message);
                    });
                } else {
                    Swal.fire(
                        "Error!",
                        "Fields 1 and 2 are Missing Fill it Properly.",
                        "error",
                    );
                }
            },
        });
    }

 function historystoreAdig(loginId) {

    let url = BASE_URL + "/historystoreAdig";

    console.log("History API URL:", url);
    console.log("Application ID:", loginId);

    $.ajax({
        url: url,
        type: "POST",
        dataType: "json",
        data: {
            applicationId: loginId,
            _token: $('meta[name="csrf-token"]').attr('content')
        },
        success: function (response) {
            console.log("History stored successfully:", response);
        },
        error: function (xhr) {
            console.error("Status:", xhr.status);
            console.error("Response:", xhr.responseText);
        }
    });
}
    function showPaymentInitiationPopupformA(
        application_id,
        loginId,
        transactionId,
        transactionDate,
        licence_name,
        form_type,
        basic_fees,
        lateFees,
        lateFeeRow,
        applicantName,
        amount,
        dbNow,
        qcfees,
        licenseName,
        formName,
        lateMonths,
        appl_type
    ) {
        // alert(appl_type);
        Swal.fire({
            title: "<span style='color:#0d6efd;'>₹ Payment Details</span>",
            html: `
                                <div class="text-start" style="font-size: 14px; padding: 10px 0;">

 <table style="width: 100%; font-size: 14px; border-collapse: collapse;">
                                        <tbody>
                                            <tr>
                                                <th style="text-align: left; padding: 6px 10px; width: 50%; color: #555;">Application ID</th>
                                                <td style="text-align: right; padding: 6px 10px; font-weight: 500;">${application_id}</td>
                                            </tr>
                                            <tr>
                                                <th style="text-align: left; padding: 6px 10px; color: #555;">Applicant Name <br> [Contractor's License]</th>
                                                <td style="text-align: right; padding: 6px 10px; font-weight: 500;">${applicantName}</td>
                                            </tr>

                                             <tr>
                                                <th style="text-align: left; padding: 6px 10px; color: #555;">Type of Application </th>
                                                <td style="text-align: right; padding: 6px 10px; font-weight: 500;">${licenseName}</td>
                                            </tr>
                                             <tr>
                                                <th style="text-align: left; padding: 6px 10px; color: #555;">Type of Form </th>
                                                <td style="text-align: right; padding: 6px 10px; font-weight: 500;">${form_type}</td>
                                            </tr>
                                            <tr>
                                                <th style="text-align: left; padding: 6px 10px; color: #555;">Date</th>
                                                <td style="text-align: right; padding: 6px 10px; font-weight: 500;">${dbNow}</td>
                                            </tr>

                                             <tr>
                                            <th style="text-align: left; padding: 10px; color: #333;">QC Staff Fee</th>
                                                <td style="text-align: right; padding: 10px; font-weight: bold; color: #0d6efd;">Rs. ${qcfees} </td>
                                            </tr>
                                            <tr>
                                            <th style="text-align: left; padding: 10px; color: #333;">Application Fees</th>
                                                <td style="text-align: right; padding: 10px; font-weight: bold; color: #0d6efd;">Rs. ${basic_fees} </td>
                                            </tr>
                                                ${lateFeeRow}
                                             <tr>
                                                 <th style="text-align: left; padding: 6px 10px; color: #555;">Total</th>
                                                    <td style="text-align: right; padding: 10px; font-weight: bold; color: #0d6efd;">Rs. ${amount}</td>
                                            </tr>






                                        </tbody>
                                    </table>




                                </div>
                            `,
            footer: `
                <div class="text-start" style="font-size: 13px;">

                    <strong>Note:</strong>
                    <span ">The total amount is exclusive of payment gateway service charges.</span>
                </div>
            `,
            // icon: "info",
            // // iconHtml: '<i class="swal2-icon" style="font-size: 1 em">ℹ️</i>',
            width: "650px",
            showCancelButton: true,
            confirmButtonText: '<span class="btn btn-primary px-4">Pay Now</span>',
            cancelButtonText: '<span class="btn btn-danger px-4">Cancel</span>',
            showCloseButton: true,
            allowOutsideClick: false,
            allowEscapeKey: false,
            buttonsStyling: false,
            preConfirm: () => {
                try {
                    const contractorPayu = window.CONTRACTOR_PAYU_CONFIG || {};
                    if (!contractorPayu.payuInitiateUrl) {
                        throw new Error('Contractor payment URL is not configured.');
                    }

                    const payuWin = window.open('', 'tnelb_contractor_payu_gateway');
                    if (!payuWin) {
                        throw new Error('Please allow pop-ups for this site to open the payment window.');
                    }

                    const payableAmount = parseFloat(amount) || 0;
                    if (payableAmount < 0.01) {
                        throw new Error('Payable amount is missing. Please refresh and try again.');
                    }

                    const form = document.createElement('form');
                    form.method = 'POST';
                    form.action = contractorPayu.payuInitiateUrl;
                    form.target = 'tnelb_contractor_payu_gateway';

                    const fields = {
                        _token: contractorPayu.csrfToken || $('meta[name="csrf-token"]').attr("content"),
                        application_id: application_id,
                        amount: payableAmount,
                        actual_fees: parseFloat(basic_fees) || 0,
                        lateFee: parseFloat(lateFees) || 0,
                        lateMonths: parseInt(lateMonths, 10) || 0,
                        qc_fees: parseFloat(qcfees) || 0,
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

                    window.__contractorPayUStarted = true;
                    watchContractorPayUPaymentProgress({
                        applicationId: application_id,
                        loginId: loginId,
                        transactionId: transactionId,
                        transactionDate: transactionDate,
                        licenceName: licence_name,
                        formType: form_type,
                        basicFees: basic_fees,
                        lateFees: lateFees,
                        lateFeeRow: lateFeeRow,
                        qcfees: qcfees,
                        applicantName: applicantName,
                        amount: payableAmount,
                        dbNow: dbNow,
                        licenseName: licenseName,
                        formName: formName,
                        appl_type: appl_type,
                        payuWin: payuWin,
                    });
                    return false;
                } catch (error) {
                    console.error('Contractor payment initiation failed:', error);
                    Swal.showValidationMessage(
                        (error && error.message) ? error.message : 'Please try again or contact support.'
                    );
                    return false;
                }
            },
        }).then((result) => {
            if (window.__contractorPayUStarted) {
                return;
            }
            if (result.dismiss === Swal.DismissReason.cancel) {
                Swal.fire({
                    title: "Payment Cancelled",
                    text: "Application is saved. You can pay later from the dashboard.",
                    icon: "info",
                    timer: 3000,
                    timerProgressBar: true
                }).then(() => {
                    window.location.href = BASE_URL + "/dashboard";
                });
            }
        });
    }

    function watchContractorPayUPaymentProgress(opts) {


        opts = opts || {};
        const applicationId = opts.applicationId;
        if (!applicationId) {
            return;
        }

        if (window.__tnelbContractorPayUMessageHandler) {
            window.removeEventListener('message', window.__tnelbContractorPayUMessageHandler);
            window.__tnelbContractorPayUMessageHandler = null;
        }

        let finished = false;

        function finishSuccess(payload) {

            if (finished) return;

            finished = true;

            clearContractorPayUWatch();

            try {
                if (opts.payuWin && !opts.payuWin.closed) {
                    opts.payuWin.close();
                }
            } catch (e) { }

            Swal.close();

            // Get payment details
            const successApplicationId =
                payload.application_id || applicationId;

            const successAmount =
                payload.amount != null ? payload.amount : opts.amount;

            const successLicenseName =
                payload.licence_name || opts.licenseName;

            const appl_type =
                payload.appl_type || opts.appl_type;

            // alert(formType);

            // Generate and display both SMS template messages
            getPaymentSuccessMessages(
                successApplicationId,
                successAmount,
                successLicenseName,
                appl_type
            );

            historystoreA(successApplicationId);

            // Show payment success popup
            showPaymentSuccessPopupformA(
                payload.application_id || applicationId,
                payload.application_id || opts.loginId || applicationId,
                payload.txnid || opts.transactionId || '',
                payload.transaction_date || opts.transactionDate || new Date().toLocaleDateString('en-GB'),
                payload.licence_name || opts.licenceName,
                payload.form_type || opts.formType,
                opts.basicFees,
                opts.lateFees,
                opts.qcfees,
                opts.lateFeeRow,
                payload.applicant_name || opts.applicantName,
                payload.amount != null ? payload.amount : opts.amount,
                opts.dbNow,
                payload.licence_name || opts.licenseName,
                opts.formName
            );
        }
        // sms js----------------------
        function getPaymentSuccessMessages(applicationId, amount, licenceName, appl_type) {

            $.ajax({
                type: "POST",
                url: BASE_URL + "/payment/success-messages",

                data: {
                    _token: $('meta[name="csrf-token"]').attr('content'),
                    application_id: applicationId,
                    amount: amount,
                    license_name: licenceName,
                    appl_type: appl_type
                },

                timeout: 15000,

                success: function (response) {

                    if (response.success && response.messages) {

                        response.messages.forEach(function (message, index) {

                            setTimeout(function () {
                                showPaymentToast(message, index);
                            }, index * 300);

                        });
                    }
                },

                error: function (xhr, status, error) {

                    console.error("Payment message error:", {
                        status: xhr.status,
                        response: xhr.responseText,
                        error: error
                    });
                }
            });
        }
        function historystoreA(loginId) {

            // alert(loginId);

            $.ajax({
                url: BASE_URL + "/historystoreA",
                type: "POST",
                data: {
                    applicationId: loginId,
                    _token: $('meta[name="csrf-token"]').attr('content')
                },
                success: function (response) {

                    console.log("History stored successfully", response);

                },
                error: function (xhr) {

                    console.error("History storage failed", xhr.responseText);

                }
            });

        }
        // --------------------------------
        function showPaymentToast(message, index) {

            let container = document.getElementById("payment-toast-container");

            if (!container) {
                container = document.createElement("div");
                container.id = "payment-toast-container";

                container.style.cssText = `
                            position: fixed;
                            top: 20px;
                            right: 20px;
                            z-index: 999999;
                            width: 380px;
                            max-width: calc(100% - 30px);
                            display: flex;
                            flex-direction: column;
                            gap: 10px;
                        `;

                document.body.appendChild(container);
            }

            const toast = document.createElement("div");

            toast.style.cssText = `
                        background: #198754;
                        color: white;
                        padding: 15px 40px 15px 15px;
                        border-radius: 8px;
                        box-shadow: 0 4px 15px rgba(0,0,0,0.2);
                        font-size: 14px;
                        line-height: 1.6;
                        position: relative;
                    `;

            const title = document.createElement("strong");
            title.textContent = index === 0
                ? "Payment Successful"
                : "Application Submitted";

            const text = document.createElement("div");
            text.textContent = message;

            const closeButton = document.createElement("button");
            closeButton.type = "button";
            closeButton.textContent = "×";

            closeButton.style.cssText = `
                        position: absolute;
                        top: 5px;
                        right: 10px;
                        border: none;
                        background: transparent;
                        color: white;
                        font-size: 23px;
                        cursor: pointer;
                    `;

            closeButton.addEventListener("click", function () {
                toast.remove();
            });

            toast.appendChild(closeButton);
            toast.appendChild(title);
            toast.appendChild(text);

            container.appendChild(toast);

            setTimeout(function () {
                toast.remove();
            }, 30000);
        }

        // -------------------------

        function finishPending(message) {
            if (finished) return;
            finished = true;
            clearContractorPayUWatch();

            try {
                if (opts.payuWin && !opts.payuWin.closed) {
                    opts.payuWin.close();
                }
            } catch (e) { }

            Swal.close();
            Swal.fire({
                icon: 'info',
                title: 'Payment in progress',
                text: message || 'Payment is being processed. Check the dashboard shortly.',
                confirmButtonText: 'OK',
            }).then(() => {
                window.location.href = BASE_URL + "/dashboard";
            });
        }

        function finishFailed(message) {
            if (finished) return;
            finished = true;
            clearContractorPayUWatch();

            try {
                if (opts.payuWin && !opts.payuWin.closed) {
                    opts.payuWin.close();
                }
            } catch (e) { }

            Swal.close();
            Swal.fire({
                icon: 'error',
                title: 'Payment not completed',
                text: message || 'Payment failed or was cancelled. You can pay again from the dashboard.',
                confirmButtonText: 'OK',
            });
        }

        function clearContractorPayUWatch() {
            if (window.__tnelbContractorPayUPopupTimer) {
                clearInterval(window.__tnelbContractorPayUPopupTimer);
                window.__tnelbContractorPayUPopupTimer = null;
            }
            if (window.__tnelbContractorPayUMessageHandler) {
                window.removeEventListener('message', window.__tnelbContractorPayUMessageHandler);
                window.__tnelbContractorPayUMessageHandler = null;
            }
        }

        Swal.fire({
            title: 'Waiting for payment',
            html: `
                <div style="padding:8px 4px 0;">
                    <div style="width:56px;height:56px;margin:0 auto 16px;border:4px solid #dbeafe;border-top-color:#0d6efd;border-radius:50%;animation:tnelb-payu-spin .8s linear infinite;"></div>
                    <p style="margin:0 0 6px;font-size:15px;color:#334155;">Complete payment in the <strong>new window</strong>.</p>
                    <p style="margin:0;font-size:13px;color:#64748b;">Keep this page open until payment finishes.</p>
                </div>
                <style>@keyframes tnelb-payu-spin{to{transform:rotate(360deg)}}</style>
            `,
            allowOutsideClick: false,
            allowEscapeKey: false,
            showConfirmButton: false,
            showCancelButton: true,
            cancelButtonText: 'Cancel waiting',
        }).then(function (result) {
            if (result.dismiss === Swal.DismissReason.cancel) {
                finished = true;
                clearContractorPayUWatch();
            }
        });

        window.__tnelbContractorPayUMessageHandler = function (event) {
            if (event.origin !== window.location.origin) return;
            const data = event.data || {};
            if (data.type === 'TNELB_PAYU_SUCCESS' && data.payload) {
                finishSuccess(data.payload);
            } else if (data.type === 'TNELB_PAYU_FAILED') {
                const payload = data.payload || {};
                finishFailed(payload.message || 'Payment failed or was cancelled in the payment window.');
            } else if (data.type === 'TNELB_PAYU_PENDING') {
                const payload = data.payload || {};
                finishPending(payload.message || 'Payment is in progress at your bank.');
            }
        };
        window.addEventListener('message', window.__tnelbContractorPayUMessageHandler);

        if (opts.payuWin) {
            if (window.__tnelbContractorPayUPopupTimer) {
                clearInterval(window.__tnelbContractorPayUPopupTimer);
            }
            window.__tnelbContractorPayUPopupTimer = setInterval(function () {
                if (finished) {
                    clearInterval(window.__tnelbContractorPayUPopupTimer);
                    window.__tnelbContractorPayUPopupTimer = null;
                    return;
                }
                try {
                    if (opts.payuWin.closed) {
                        clearInterval(window.__tnelbContractorPayUPopupTimer);
                        window.__tnelbContractorPayUPopupTimer = null;
                        if (!finished) {
                            finishPending('Payment window was closed. If payment is still processing, check the dashboard.');
                        }
                    }
                } catch (e) { }
            }, 1500);
        }
    }

    window.paymentAppId = null;
    window.paymentFormType = null;
    function showPaymentSuccessPopupformA(
        application_id,
        loginId,
        transactionId,
        transactionDate,
        licence_name,
        form_type,
        basic_fees,
        lateFees,
        qcfees,
        lateFeeRow,
        applicantName,
        amount,
        dbNow,
        licenseName,
        formName,
    ) {
        //  alert(licenseName);
        $("#ps_applicantName").text(applicantName);
        $("#ps_applicationId").text(loginId);
        $("#ps_licenceName").text(licenseName);
        $("#ps_transactionId").text(transactionId);
        $("#ps_transactionDate").text(transactionDate);
        $("#ps_amount").text(amount);

        // store for receipt & PDF buttons
        window.paymentAppId = loginId;

        // alert(paymentAppId);
        // exit;
        window.paymentFormType = form_type;

        ((window.licenseName = licenseName),
            (window.formName = formName),
            // alert(formName);
            $("#paymentSuccessModalcontractor").modal({
                backdrop: "static",
                keyboard: false,
            }));

        $("#paymentSuccessModalcontractor").modal("show");
        // alert(BASE_URL);
        $("#contractorGoToDashboardBtn").attr("href", BASE_URL + "/dashboard");

    }

    $(document).off("click.contractorDashboard", "#contractorGoToDashboardBtn")
        .on("click.contractorDashboard", "#contractorGoToDashboardBtn", function (e) {
            // alert(BASE_URL);
            e.preventDefault();
            window.location.href = BASE_URL + "/dashboard";
        });

    function paymentreceiptformA() {
        // alert('1111');
        if (!window.paymentAppId) {
            alert("Application ID not found!");
            return;
        }
        // alert(paymentAppId);
        window.open(`${BASE_URL}/payment-receipt/${window.paymentAppId}`, "_blank");
    }

    function downloadPDFformApdf() {
        if (!window.paymentAppId) {
            return alert("Application ID not found!");
        }

        let path = "";

        switch (window.formName) {
            case "A":
                path = "generatea-pdf";
                break;
            case "B":
                path = "generateb-pdf";
                break;
            case "SB":
                path = "generatesb-pdf";
                break;
            case "SA":
                path = "generatesa-pdf";
                break;
            default:
                alert("Invalid form type!");
                return;
        }

        window.open(`${BASE_URL}/${path}/${window.paymentAppId}`, "_blank");
    }

    $("#closePopup").on("click", function () {
        $("#pdfPopup").fadeOut(function () {
            window.location.href = BASE_URL + "/dashboard";
        });
    });
    // -------------------------------------------------------------------------------------formA end--------------

    // ---------------verify formA license---------------
    function verifyCompetencyCertificate(e, btn) {
        e.preventDefault();

        const $parent = $(btn).closest(".row");
        let licenseNumber = $parent.find(".competency_number").val().trim();
        const date = $parent.find(".competency_validity").val().trim();
        const resultBox = $parent.find(".competency_verify_result");
        const statusInput = $parent.find(".proprietor_cc_verify"); // fixed selector

        const prefixPattern = /^(WH|C|B|L)/i;

        if (!licenseNumber || !date) {
            resultBox.text("⚠️ Enter license number and date.");
            statusInput.val("0");
            return;
        }

        // hide the blade Valid/Invalid block
        $parent.find(".license-status").hide();

        if (!prefixPattern.test(licenseNumber)) {
            resultBox.html(
                `<span class="text-danger">⚠️ License number must start with WH, C, or B, L.</span>`,
            );
            statusInput.val("0");
            return;
        }

        // Remove prefix (if needed by backend)
        licenseNumber = licenseNumber.replace(/^(WH|C|B)/i, "");

        resultBox.html(`<span class="text-info">Verifying...</span>`);

        $.ajax({
            url: BASE_URL + "/verifylicenseformAccc",
            method: "POST",
            data: {
                license_number: licenseNumber,
                date: date,
                _token: $('meta[name="csrf-token"]').attr("content"),
            },
            success: function (response) {
                if (response.exists) {
                    resultBox.html(
                        `<span class="text-success">&#10004; Valid License.</span>`,
                    );
                    statusInput.val("1"); // append 1 for valid
                } else {
                    resultBox.html(
                        `<span class="text-danger">&#10060; Invalid License.</span>`,
                    );
                    statusInput.val("0"); // append 0 for invalid
                }
            },
            error: function (xhr) {
                resultBox.html(
                    `<span class="text-danger">🚫 Error verifying license. Try again.</span>`,
                );
                statusInput.val("0");
                console.error(xhr.responseText);
            },
        });
    }

    function verifyCompetencyCertificateincrease(e, btn) {
        e.preventDefault();

        const $parent = $(btn).closest(`[class^="competency-fields-"]`);
        let licenseNumber = $parent.find(".competency_number").val().trim();
        const date = $parent.find(".competency_validity").val().trim();
        const resultBox = $parent.find(".competency_verify_result");
        const statusInput = $parent.find(".competency_status"); //  Hidden input box to store status (1/0)

        const prefixPattern = /^(WH|C|B)/i;

        if (!licenseNumber || !date) {
            resultBox.text("⚠️ Enter license number and date.");
            statusInput.val("0"); //  Not verified
            return;
        }

        if (!prefixPattern.test(licenseNumber)) {
            resultBox.html(
                `<span class="text-danger">⚠️ License number must start with WH, C, or B.</span>`,
            );
            statusInput.val("0"); //  Not verified
            return;
        }

        // Strip prefix
        licenseNumber = licenseNumber.replace(/^(WH|C|B)/i, "");

        resultBox.html(`<span class="text-info">Verifying...</span>`);

        $.ajax({
            url: BASE_URL + "/verifylicenseformAccc",
            method: "POST",
            data: {
                license_number: licenseNumber,
                date: date,
                _token: $('meta[name="csrf-token"]').attr("content"),
            },
            success: function (response) {
                if (response.exists) {
                    resultBox.html(
                        `<span class="text-success">&#10004; Valid License.</span>`,
                    );
                    statusInput.val("1");
                } else {
                    resultBox.html(
                        `<span class="text-danger">&#10060; Invalid License.</span>`,
                    );
                    statusInput.val("0");
                }
            },
            error: function (xhr) {
                resultBox.html(
                    `<span class="text-danger">🚫 Error verifying license. Try again.</span>`,
                );
                statusInput.val("0");
                console.error(xhr.responseText);
            },
        });
    }

    // ----------------------------------------
    function verifyeaCertificateincrease(e, btn) {
        e.preventDefault();

        const $parent = $(btn).closest(".row");
        const licenseNumberInput = $parent.find(".ea_license_number_index");
        const dateInput = $parent.find(".ea_license_validity_index");
        const resultBox = $parent.find(".verifyeaincrease_result");
        const statusInput = $parent.find(".contactor_license_verify"); //  Actual input field for status

        let licenseNumber = licenseNumberInput.val().trim();
        const date = dateInput.val().trim();

        const prefixPattern = /^(EA|L)/i;

        if (!licenseNumber || !date) {
            resultBox.text("⚠️ Enter license number and date.");
            statusInput.val("0");
            return;
        }

        if (!prefixPattern.test(licenseNumber)) {
            resultBox.html(
                `<span class="text-danger">⚠️ License number must start with EA or L.</span>`,
            );
            statusInput.val("0");
            return;
        }

        licenseNumber = licenseNumber.replace(/^EA/i, "");
        resultBox.html(`<span class="text-info">Verifying...</span>`);

        $.ajax({
            url: BASE_URL + "/verifylicenseformAea_appl",
            method: "POST",
            data: {
                license_number: licenseNumber,
                date: date,
                _token: $('meta[name="csrf-token"]').attr("content"),
            },
            success: function (response) {
                if (response.exists) {
                    resultBox.html(
                        `<span class="text-success">&#10004; Valid License.</span>`,
                    );
                    statusInput.val("1");
                } else {
                    resultBox.html(
                        `<span class="text-danger">&#10060; Invalid License.</span>`,
                    );
                    statusInput.val("0");
                }
            },
            error: function (xhr) {
                resultBox.html(
                    `<span class="text-danger">🚫 Error verifying license. Try again.</span>`,
                );
                statusInput.val("0");
                console.error(xhr.responseText);
            },
        });
    }

    function verifyeaCertificate(e, btn) {
        e.preventDefault();
        // alert('111');
        const $parent = $(btn).closest(".row");
        let licenseNumber = $parent.find(".ea_license_number").val().trim();
        const date = $parent.find(".ea_validity").val().trim();
        const resultBox = $parent.find(".competency_verifyea_result");
        const statusInput = $parent.find(".proprietor_contractor_verify"); // fixed to match hidden input

        const prefixPattern = /^(EA|L|ESA|ESB|EB)/i;

        // ✅ Hide the license-status block immediately on verify click
        $parent.find(".license-status").hide();

        if (!licenseNumber || !date) {
            resultBox.text("⚠️ Enter license number and date.");
            statusInput.val("0");
            return;
        }

        if (!prefixPattern.test(licenseNumber)) {
            resultBox.html(
                `<span class="text-danger">⚠️ License number must start with EA or ESA or ESB or EB Or LA.</span>`,
            );
            statusInput.val("0");
            return;
        }

        // Remove prefix for backend if required
        licenseNumber = licenseNumber.replace(/^EA/i, "");
        resultBox.html(`<span class="text-info">Verifying...</span>`);

        $.ajax({
            url: BASE_URL + "/verifylicenseformAea_appl",
            method: "POST",
            data: {
                license_number: licenseNumber,
                date: date,
                _token: $('meta[name="csrf-token"]').attr("content"),
            },
            success: function (response) {
                if (response.exists) {
                    resultBox.html(
                        `<span class="text-success">&#10004; Valid License.</span>`,
                    );
                    statusInput.val("1"); // ✅ Mark as verified
                } else {
                    resultBox.html(
                        `<span class="text-danger">&#10060; Invalid License.</span>`,
                    );
                    statusInput.val("0");
                }
            },
            error: function (xhr) {
                resultBox.html(
                    `<span class="text-danger">🚫 Error verifying license. Try again Check Date Properly.</span>`,
                );
                statusInput.val("0");
                console.error(xhr.responseText);
            },
        });
    }

    // ----recent added---------------------
    function verifyeaCertificateprevoius(e, btn) {
        e.preventDefault();

        const $parent = $(btn).closest(".previous-license-fields");
        let licenseNumber = $parent
            .find(".previous_application_number")
            .val()
            .trim();
        const date = $parent.find(".previous_application_validity").val().trim();
        const resultBox = $parent.find("#verifyea_result");
        const hiddenInput = $parent.find(".previous_contractor_license_verify");

        $parent.find(".license-status").hide();
        const prefixPattern = /^(EA|LEA)/i;

        if (!licenseNumber || !date) {
            resultBox.text("⚠️ Enter license number and date.");
            hiddenInput.val(""); // keep null on missing input
            return;
        }

        if (!prefixPattern.test(licenseNumber)) {
            resultBox.html(
                `<span class="text-danger">⚠️ License number must start with EA or LEA.</span>`,
            );
            hiddenInput.val("0"); // invalid
            return;
        }

        // Normalize EA prefix
        licenseNumber = licenseNumber.replace(/^EA/i, "");
        resultBox.html(`<span class="text-info">Verifying...</span>`);

        $.ajax({
            url: BASE_URL + "/verifylicenseformAea_appl",
            method: "POST",
            data: {
                license_number: licenseNumber,
                date: date,
                _token: $('meta[name="csrf-token"]').attr("content"),
            },
            success: function (response) {
                if (response.exists) {
                    resultBox.html(
                        `<span class="text-success"><i class="fa fa-check"></i> Valid License</span>`,
                    );
                    hiddenInput.val("1"); // ✅ valid
                } else {
                    resultBox.html(
                        `<span class="text-danger">&#10060; Invalid License.</span>`,
                    );
                    hiddenInput.val("0"); // ❌ invalid
                }
            },
            error: function (xhr) {
                resultBox.html(
                    `<span class="text-danger">🚫 Error verifying license. Try again.</span>`,
                );
                hiddenInput.val("0"); // mark invalid on error
                console.error(xhr.responseText);
            },
        });
    }

    // -----------------staff recent certificate check------------------------
    function validatestaffcertificate(e, btn) {
        e.preventDefault();

        const $row = $(btn).closest("tr");
        // ✅ Hide backend-rendered status immediately
        $row.find(".license-status").hide();

        const $tableBody = $row.closest("tbody");
        const index = $tableBody.find("tr").index($row);

        let licenseNumber = $row.find(".cc_number").val().trim();
        const date = $row.find(".cc_validity").val().trim();
        const resultBox = $row.find(".competency_verify_result");
        const hiddenInput = $row.find(".staff_cc_verify");

        if (!licenseNumber || !date) {
            resultBox.html(
                `<span class="text-danger">⚠️ Enter license number and validity date.</span>`,
            );
            hiddenInput.val("0");
            return;
        }

        // ✅ First row rule
        if (index === 0) {
            const startsWithC = /^C|LC/i.test(licenseNumber);
            if (!startsWithC) {
                resultBox.html(
                    `<span class="text-danger">⚠️ First row license must start with 'C' or 'LC'.</span>`,
                );
                hiddenInput.val("0");
                return;
            }
        } else {
            const prefixPattern = /^(H|C|B|LH|LB|LC)/i;
            if (!prefixPattern.test(licenseNumber)) {
                resultBox.html(
                    `<span class="text-danger">⚠️ License must start with H, C, B or L.</span>`,
                );
                hiddenInput.val("0");
                return;
            }
        }

        const strippedNumber = licenseNumber.replace(/^(WH|C|B|L|H)/i, "");
        resultBox.html(`<span class="text-info">Verifying...</span>`);

        const ajaxUrl =
            index === 0 ? "/verifylicensecc_slicense" : "/verifylicenseformAccc";

        $.ajax({
            url: BASE_URL + ajaxUrl,
            method: "POST",
            data: {
                license_number: strippedNumber,
                date: date,
                _token: $('meta[name="csrf-token"]').attr("content"),
            },
            success: function (response) {
                if (response.exists) {
                    resultBox.html(
                        `<span class="text-success small"><i class="fa fa-check"></i> Valid License</span>`,
                    );
                    hiddenInput.val("1"); // ✅ valid
                } else {
                    resultBox.html(
                        `<span class="text-danger"> Invalid License.</span>`,
                    );
                    hiddenInput.val("0"); // ❌ invalid
                }
            },
            error: function (xhr) {
                resultBox.html(
                    `<span class="text-danger">🚫 Error verifying license. Try again.</span>`,
                );
                hiddenInput.val("0");
                console.error(xhr.responseText);
            },
        });
    }

    function fillProprietorForm(data) {
        const $section = $("#proprietor-sectionfresh");
        $section.find(".error").remove();

        function showError($field, msg) {
            $field
                .closest(".col-md-6, .col-md-5, .col-md-4, .col-md-12")
                .append(`<span class="error text-danger">${msg}</span>`);
        }

        // Fill basics
        $section.find("input[name='proprietor_name[]']").val(data.name);
        $section.find("input[name='fathers_name[]']").val(data.father);
        $section.find("input[name='age[]']").val(data.age);
        $section.find("textarea[name='proprietor_address[]']").val(data.addr);
        $section.find("input[name='qualification[]']").val(data.qual);
        $section.find("input[name='present_business[]']").val(data.bus);

        // Errors
        if (!data.father)
            showError(
                $section.find("input[name='fathers_name[]']"),
                "Father/Husband name required",
            );
        if (!data.age)
            showError($section.find("input[name='age[]']"), "Age required");
        if (!data.addr)
            showError(
                $section.find("textarea[name='proprietor_address[]']"),
                "Address required",
            );
        if (!data.qual)
            showError(
                $section.find("input[name='qualification[]']"),
                "Qualification required",
            );
        if (!data.bus)
            showError(
                $section.find("input[name='present_business[]']"),
                "Present business required",
            );

        /* ---------------- COMPETENCY ---------------- */
        $section
            .find(
                `input[name^='competency_certificate_holding'][value="${data.competency}"]`,
            )
            .prop("checked", true);
        if (data.competency === "yes") {
            toggleCompetencyFields("proprietor", true);
            $section
                .find("input[name='competency_certificate_number[]']")
                .val(data.certno);
            $section
                .find("input[name='competency_certificate_validity[]']")
                .val(data.validity);

            if (!data.certno)
                showError(
                    $section.find("input[name='competency_certificate_number[]']"),
                    "Certificate number required",
                );
            if (!data.validity)
                showError(
                    $section.find(
                        "input[name='competency_certificate_validity[]']",
                    ),
                    "Validity date required",
                );
        }

        /* ---------------- EMPLOYMENT ---------------- */
        $section
            .find(`input[name^='presently_employed'][value="${data.employed}"]`)
            .prop("checked", true);
        if (data.employed === "yes") {
            toggleEmploymentFields("proprietor", true);
            $section
                .find("input[name='presently_employed_name[]']")
                .val(data.empname);
            $section
                .find("textarea[name='presently_employed_address[]']")
                .val(data.empaddr);

            if (!data.empname)
                showError(
                    $section.find("input[name='presently_employed_name[]']"),
                    "Employer name required",
                );
            if (!data.empaddr)
                showError(
                    $section.find("textarea[name='presently_employed_address[]']"),
                    "Employer address required",
                );
        }

        /* ---------------- EXPERIENCE ---------------- */
        $section
            .find(`input[name^='previous_experience'][value="${data.experience}"]`)
            .prop("checked", true);
        if (data.experience === "yes") {
            toggleExperienceFields("proprietor", true);
            $section
                .find("input[name='previous_experience_name[]']")
                .val(data.expname);
            $section
                .find("textarea[name='previous_experience_address[]']")
                .val(data.expaddr);
            $section
                .find("input[name='previous_experience_lnumber[]']")
                .val(data.explic);
            $section
                .find("input[name='previous_experience_lnumber_validity[]']")
                .val(data.expval);

            if (!data.expname)
                showError(
                    $section.find("input[name='previous_experience_name[]']"),
                    "Contractor name required",
                );
            if (!data.expaddr)
                showError(
                    $section.find("textarea[name='previous_experience_address[]']"),
                    "Contractor address required",
                );
            if (!data.explic)
                showError(
                    $section.find("input[name='previous_experience_lnumber[]']"),
                    "Licence number required",
                );
            if (!data.expval)
                showError(
                    $section.find(
                        "input[name='previous_experience_lnumber_validity[]']",
                    ),
                    "Validity date required",
                );
        }

        // Scroll
        $section[0].scrollIntoView({ behavior: "smooth", block: "start" });
    }

    // -------------------------form a Return---------------------------------------------------

    $("#competency_form_a_return").on("submit", async function (e) {
        e.preventDefault();


        let formData = new FormData(this);
        let submitter = e.originalEvent?.submitter;
        let actionType = "submit";
        if ($(submitter).hasClass("save-draft")) {
            actionType = "draft";
        }

        $(".error").text("");
        let isValid = true;

        let isValiddraft = true;

        let applicantName = $("#applicant_name").val().trim();
        let addressLine1 = $("#address_line1").val()?.trim() || "";
        let addressLine2 = $("#address_line2").val()?.trim() || "";
        let city = $("#city").val()?.trim() || "";
        let state = $("#state").val()?.trim() || "";
        let district = $("#district").val()?.trim() || "";
        let pincode = $("#pincode").val()?.trim() || "";

        let license_number =
            $("input[name='license_number']").val()?.trim() || "";

        let appl_type =
            $("input[name='appl_type']").val()?.trim() || "";

        let old_application =
            $("input[name='old_application']").val()?.trim() || "";


        // alert(appl_type);

        formData.append("module", $("input[name='module']").val());
        formData.append("appl_type", $("input[name='appl_type']").val());
        // formData.append("license_name", $("input[name='upload_license_name']").val());

        let addressInvalid =
            addressLine1 === "" ||
            city === "" ||
            state === "" ||
            (state === "Tamil Nadu" && district === "") ||
            pincode === "" ||
            !/^\d{6}$/.test(pincode);


        if (applicantName === "" || addressInvalid) {

            Swal.fire({
                icon: "error",
                width: 450,
                text: "Fill Applicant Name and all mandatory Address fields correctly to Save."
            });

            if (applicantName === "") {
                $("#applicant_name_error").text("Name is required.");
            }

            if (addressLine1 === "") {
                $("#address_line1_error").text("Address Line 1 is required.");
            }

            if (city === "") {
                $("#city_error").text("Village / Town / City is required.");
            }

            if (state === "") {
                $("#state_error").text("State is required.");
            }

            if (state === "Tamil Nadu" && district === "") {
                $("#district_error").text("District is required.");
            }

            if (pincode === "") {
                $("#pincode_error").text("Pincode is required.");
            } else if (!/^\d{6}$/.test(pincode)) {
                $("#pincode_error").text("Enter a valid 6-digit Pincode.");
            }

            $(".nav-item").each(function () {
                if ($(this).text().trim() === "Basic Details") {
                    $(this).addClass("tab-error-bg");
                    $(this).trigger("click");
                }
            });

            const ownershipNotice = document.querySelector(".text-red");

            if (ownershipNotice) {
                ownershipNotice.style.color = "red";
                ownershipNotice.style.fontWeight = "bold";
                ownershipNotice.scrollIntoView({
                    behavior: "smooth",
                    block: "center",
                });
            }

            return;
            isValid = false;
        }

        // Clear errors when entering values
        $("#applicant_name").on("keyup", function () {
            if ($(this).val().trim() !== "") {
                $("#applicant_name_error").text("");
            }
        });

        $("#address_line1, #city, #pincode").on("input", function () {
            if ($(this).val().trim() !== "") {
                $("#" + this.id + "_error").text("");
            }
        });

        $("#state, #district").on("change", function () {
            if ($(this).val().trim() !== "") {
                $("#" + this.id + "_error").text("");
            }
        });

        // -----------------------------------------

        let proprietor = [];

        // Collect all proprietor rows
        $("#proprietor-section tbody tr").each(function () {

            let $tr = $(this);
            let $tds = $tr.find("td");

            let id = $tr.data("id") || null;

            proprietor.push({

                id: id,

                proprietor_name:
                    $tds.eq(0).attr("data-name") ||
                    $tds.eq(0).find("input").val() ||
                    $tds.eq(0).text().trim(),

                fathers_name:
                    $tds.eq(1).text().trim(),

                dob:
                    $tds.eq(2).attr("data-dob") || "",

                age:
                    $tds.eq(2).attr("data-age") || "",

                proprietor_address:
                    $tds.eq(3).text().trim(),

                age_proof:
                    $tds.eq(2).attr("data-age_proof") || "",

                qualification:
                    $tds.eq(4).attr("data-qualification") || "",

                qualification_text:
                    $tds.eq(4).attr("data-qual_text") || "",

                qual_proof:
                    $tds.eq(4).attr("data-qual_proof") || "",

                present_business:
                    $tds.eq(5).text().trim(),

                competency:
                    $tds.eq(6).attr("data-competency") || "",

                competency_certno:
                    $tds.eq(6).attr("data-certno") || "",

                ccfirstissue:
                    $tds.eq(6).attr("data-ccfirstissue") || "",

                ccvalidityfrom:
                    $tds.eq(6).attr("data-ccvalidityfrom") || "",

                ccvalidityto:
                    $tds.eq(6).attr("data-ccvalidityto") || "",

                expverify:
                    $tds.eq(6).attr("data-expverify") || "",

                ownership_type:
                    $tds.eq(9).find("input[name='ownership_type[]']").val() ||
                    $tds.eq(9).attr("data-ownership") ||
                    "",

                row_index:
                    $tr.find("input[name='row_index[]']").val() ||
                    $tr.attr("data-row-index") ||
                    ""

            });

        });

        // Append proprietor JSON
        formData.append(
            "proprietor",
            JSON.stringify(proprietor)
        );

        // Append individually indexed proprietor data
        proprietor.forEach((p, index) => {

            formData.append(`proprietor_id[${index}]`, p.id ?? "");

            formData.append(`proprietor_name[${index}]`, p.proprietor_name);
            formData.append(`fathers_name[${index}]`, p.fathers_name);
            formData.append(`ownership_type[${index}]`, p.ownership_type);

            formData.append(`age[${index}]`, p.age);
            formData.append(`dob[${index}]`, p.dob);

            formData.append(
                `proprietor_address[${index}]`,
                p.proprietor_address
            );

            formData.append(`qualification[${index}]`, p.qualification);
            formData.append(`qual_text[${index}]`, p.qualification_text);

            formData.append(`present_business[${index}]`, p.present_business);

            formData.append(`competency[${index}]`, p.competency);

            formData.append(
                `competency_certno[${index}]`,
                p.competency_certno
            );

            formData.append(`ccfirstissue[${index}]`, p.ccfirstissue);

            formData.append(
                `ccvalidityfrom[${index}]`,
                p.ccvalidityfrom
            );

            formData.append(
                `ccvalidityto[${index}]`,
                p.ccvalidityto
            );

            formData.append(`expverify[${index}]`, p.expverify);

            formData.append(`age_proof[${index}]`, p.age_proof);
            formData.append(`qual_proof[${index}]`, p.qual_proof);

            formData.append(`row_index[${index}]`, p.row_index);

            formData.append(
                `partner_age_proof[${index}]`,
                p.age_proof
            );

            formData.append(
                `partner_qual_proof[${index}]`,
                p.qual_proof
            );

            formData.append(`partner_row_index[${index}]`, p.row_index);

        });

        // partner push-----------------
        let partners = [];

        // Collect all partner rows
        $("#partner-section table tbody tr").each(function () {

            let $tr = $(this);
            let $tds = $tr.find("td");

            let id = $tr.data("id") || null;

            partners.push({

                id: id,

                proprietor_name:
                    $tds.eq(0).attr("data-name") ||
                    $tds.eq(0).find("input").val() ||
                    $tds.eq(0).text().trim(),

                fathers_name:
                    $tds.eq(1).text().trim(),

                dob:
                    $tds.eq(2).attr("data-dob") || "",

                age:
                    $tds.eq(2).attr("data-age") || "",

                age_proof:
                    $tds.eq(2).attr("data-age_proof") || "",

                qual_proof:
                    $tds.eq(4).attr("data-qual_proof") || "",

                proprietor_address:
                    $tds.eq(3).text().trim(),

                qualification:
                    $tds.eq(4).attr("data-qualification") || "",

                qualification_text:
                    $tds.eq(4).attr("data-qual_text") || "",

                present_business:
                    $tds.eq(5).text().trim(),

                competency:
                    $tds.eq(6).attr("data-competency") || "",

                competency_certno:
                    $tds.eq(6).attr("data-certno") || "",

                ccfirstissue:
                    $tds.eq(6).attr("data-ccfirstissue") || "",

                ccvalidityfrom:
                    $tds.eq(6).attr("data-ccvalidityfrom") || "",

                ccvalidityto:
                    $tds.eq(6).attr("data-ccvalidityto") || "",

                ccverify:
                    $tds.eq(6).attr("data-ccverify") ?? "",

                ownership_type:
                    $tds.eq(7).find("input[name='ownership_type[]']").val() ||
                    $tds.eq(7).attr("data-ownership") ||
                    "pt",

                row_index:
                    $tr.attr("data-row-index") || ""

            });
        });

        // Append partners JSON
        formData.append(
            "partners",
            JSON.stringify(partners)
        );

        // Append individually indexed partner data
        partners.forEach((p, index) => {

            formData.append(`partner_id[${index}]`, p.id ?? "");

            formData.append(
                `partner_name[${index}]`,
                p.proprietor_name
            );

            formData.append(
                `partner_fathers_name[${index}]`,
                p.fathers_name
            );

            formData.append(
                `partner_ownership_type[${index}]`,
                p.ownership_type
            );

            formData.append(`partner_age[${index}]`, p.age);
            formData.append(`partner_dob[${index}]`, p.dob);

            formData.append(
                `partner_proprietor_address[${index}]`,
                p.proprietor_address
            );

            formData.append(
                `partner_qualification[${index}]`,
                p.qualification
            );

            formData.append(
                `partner_qual_text[${index}]`,
                p.qualification_text
            );

            formData.append(
                `partner_present_business[${index}]`,
                p.present_business
            );

            formData.append(
                `partner_competency[${index}]`,
                p.competency
            );

            formData.append(
                `partner_competency_certno[${index}]`,
                p.competency_certno
            );

            formData.append(
                `partner_ccfirstissue[${index}]`,
                p.ccfirstissue
            );

            formData.append(
                `partner_ccvalidityfrom[${index}]`,
                p.ccvalidityfrom
            );

            formData.append(
                `partner_ccvalidityto[${index}]`,
                p.ccvalidityto
            );

            formData.append(
                `partner_ccverify[${index}]`,
                p.ccverify
            );

            formData.append(
                `partner_age_proof[${index}]`,
                p.age_proof
            );

            formData.append(
                `partner_qual_proof[${index}]`,
                p.qual_proof
            );

            formData.append(
                `partner_row_index[${index}]`,
                p.row_index
            );

        });
        // ------------director push--------------

        // let directors = [];

        // // Collect all director rows
        // $("#director-section table tbody tr").each(function () {

        //     let $tr = $(this);
        //     let $tds = $tr.find("td");

        //     let id = $tr.data("id") || null;

        //     directors.push({

        //         id: id,

        //        proprietor_name:
        //         $tds.eq(0).attr("data-name") ||
        //         $tds.eq(0).find("input").val() ||
        //         $tds.eq(0).text().trim(),

        //         managing_director:
        //             $tds.eq(0).attr("data-managing_director") || "no",

        //         fathers_name:
        //             $tds.eq(1).text().trim(),

        //         dob:
        //             $tds.eq(2).attr("data-dob") || "",

        //         age:
        //             $tds.eq(2).attr("data-age") || "",

        //         age_proof: $tds.eq(2).attr("data-age_proof") || "",
        //         qual_proof: $tds.eq(4).attr("data-qual_proof") || "",

        //         proprietor_address:
        //             $tds.eq(3).text().trim(),

        //         qualification:
        //             $tds.eq(4).attr("data-qualification") || "",

        //              age_proof: $tds.eq(2).attr("data-age_proof") || "",
        //              qual_proof: $tds.eq(4).attr("data-qual_proof") || "",

        //         qualification_text:
        //             $tds.eq(4).attr("data-qual_text") || "",

        //         present_business:
        //             $tds.eq(5).text().trim(),

        //         competency:
        //             $tds.eq(6).attr("data-competency") || "",

        //         competency_certno:
        //             $tds.eq(6).attr("data-certno") || "",

        //         ccfirstissue:
        //             $tds.eq(6).attr("data-ccfirstissue") || "",

        //         ccvalidityfrom:
        //             $tds.eq(6).attr("data-ccvalidityfrom") || "",

        //         ccvalidityto:
        //             $tds.eq(6).attr("data-ccvalidityto") || "",

        //         ccverify:
        //             $tds.eq(6).attr("data-ccverify") ?? "",

        //         ownership_type:
        //             $tds.eq(7).find("input[name='ownership_type[]']").val() ||
        //             $tds.eq(7).attr("data-ownership") ||
        //             ""

        //     });
        // });

        // // Append directors JSON
        // formData.append(
        //     "directors",
        //     JSON.stringify(directors)
        // );

        // // Append individually indexed data
        // directors.forEach((p, index) => {

        //     formData.append(
        //         `director_id[${index}]`,
        //         p.id ?? ""
        //     );

        //     formData.append(
        //         `director_name[${index}]`,
        //         p.proprietor_name
        //     );

        //     // Managing Director - keep unchanged
        //     formData.append(
        //         `director_managing_director[${index}]`,
        //         p.managing_director
        //     );

        //     formData.append(
        //         `director_fathers_name[${index}]`,
        //         p.fathers_name
        //     );

        //     formData.append(
        //         `director_ownership_type[${index}]`,
        //         p.ownership_type
        //     );

        //     formData.append(
        //         `director_age[${index}]`,
        //         p.age
        //     );

        //     formData.append(
        //         `director_dob[${index}]`,
        //         p.dob
        //     );

        //     formData.append(
        //         `director_proprietor_address[${index}]`,
        //         p.proprietor_address
        //     );

        //     formData.append(
        //         `director_qualification[${index}]`,
        //         p.qualification
        //     );

        //     formData.append(
        //         `director_qual_text[${index}]`,
        //         p.qualification_text
        //     );

        //     formData.append(
        //         `director_present_business[${index}]`,
        //         p.present_business
        //     );

        //     formData.append(
        //         `director_competency[${index}]`,
        //         p.competency
        //     );

        //     formData.append(
        //         `director_competency_certno[${index}]`,
        //         p.competency_certno
        //     );

        //     formData.append(
        //         `director_ccfirstissue[${index}]`,
        //         p.ccfirstissue
        //     );

        //     formData.append(
        //         `director_ccvalidityfrom[${index}]`,
        //         p.ccvalidityfrom
        //     );

        //     formData.append(
        //         `director_ccvalidityto[${index}]`,
        //         p.ccvalidityto
        //     );

        //        formData.append(
        //         `director_age_proof[${index}]`,
        //         p.age_proof
        //     );

        //     formData.append(
        //         `director_qual_proof[${index}]`,
        //         p.qual_proof
        //     );

        //     formData.append(
        //         `director_ccverify[${index}]`,
        //         p.ccverify
        //     );

        //         formData.append(
        //         `director_age_proof[${index}]`,
        //         p.age_proof
        //     );

        //     formData.append(
        //         `director_qual_proof[${index}]`,
        //         p.qual_proof
        //     );

        //     formData.append(`director_row_index[${index}]`, p.row_index);

        // });

       
     // ------------director push--------------
let directors = [];

// Collect all director rows
$("#director-section table tbody tr").each(function () {

    let $tr = $(this);
    let $tds = $tr.find("td");

    let id = $tr.attr("data-id") || $tr.data("id") || null;

    directors.push({

        id: id,

        proprietor_name:
            $tds.eq(0).attr("data-name") ||
            $tds.eq(0).find("input").val() ||
            $tds.eq(0).text().trim(),

        managing_director:
            $tds.eq(0).attr("data-managing_director") || "NO",

        fathers_name:
            $tds.eq(1).text().trim(),

        dob:
            $tds.eq(2).attr("data-dob") || "",

        age:
            $tds.eq(2).attr("data-age") || "",

        age_proof:
            $tds.eq(2).attr("data-age_proof") || "",

        qual_proof:
            $tds.eq(4).attr("data-qual_proof") || "",

        proprietor_address:
            $tds.eq(3).text().trim(),

        qualification:
            $tds.eq(4).attr("data-qualification") || "",

        qualification_text:
            $tds.eq(4).attr("data-qual_text") || "",

        present_business:
            $tds.eq(5).text().trim(),

        competency:
            $tds.eq(6).attr("data-competency") || "no",

        competency_certno:
            $tds.eq(6).attr("data-certno") || "",

        ccfirstissue:
            $tds.eq(6).attr("data-ccfirstissue") || "",

        ccvalidityfrom:
            $tds.eq(6).attr("data-ccvalidityfrom") || "",

        ccvalidityto:
            $tds.eq(6).attr("data-ccvalidityto") || "",

        ccverify:
            $tds.eq(6).attr("data-ccverify") || "",

        ownership_type:
            $tds.eq(7).find("input[name='ownership_type[]']").val() ||
            $tds.eq(7).attr("data-ownership") ||
            "dr",

        row_index:
            $tr.attr("data-row-index") || ""

    });

});

// ==========================================
// MANAGING DIRECTOR VALIDATION
// Keep only one Managing Director
// ==========================================

let managingDirectorFound = false;

directors.forEach((director) => {

    if (
        String(director.managing_director).toLowerCase() === "yes"
    ) {

        if (managingDirectorFound) {
            director.managing_director = "NO";
        } else {
            director.managing_director = "YES";
            managingDirectorFound = true;
        }

    } else {
        director.managing_director = "NO";
    }

});

// ==========================================
// APPEND DIRECTORS JSON
// ==========================================

formData.append(
    "directors",
    JSON.stringify(directors)
);

// ==========================================
// APPEND INDIVIDUAL DIRECTOR DATA
// ==========================================

directors.forEach((p, index) => {

    formData.append(`director_id[${index}]`, p.id ?? "");

    formData.append(`director_name[${index}]`, p.proprietor_name);

    formData.append(
        `director_managing_director[${index}]`,
        p.managing_director
    );

    formData.append(
        `director_fathers_name[${index}]`,
        p.fathers_name
    );

    formData.append(
        `director_ownership_type[${index}]`,
        "dr"
    );

    formData.append(`director_age[${index}]`, p.age);
    formData.append(`director_dob[${index}]`, p.dob);

    formData.append(
        `director_proprietor_address[${index}]`,
        p.proprietor_address
    );

    formData.append(
        `director_qualification[${index}]`,
        p.qualification
    );

    formData.append(
        `director_qual_text[${index}]`,
        p.qualification_text
    );

    formData.append(
        `director_present_business[${index}]`,
        p.present_business
    );

    formData.append(
        `director_competency[${index}]`,
        p.competency
    );

    formData.append(
        `director_competency_certno[${index}]`,
        p.competency_certno
    );

    formData.append(
        `director_ccfirstissue[${index}]`,
        p.ccfirstissue
    );

    formData.append(
        `director_ccvalidityfrom[${index}]`,
        p.ccvalidityfrom
    );

    formData.append(
        `director_ccvalidityto[${index}]`,
        p.ccvalidityto
    );

    formData.append(
        `director_ccverify[${index}]`,
        p.ccverify
    );

    formData.append(
        `director_age_proof[${index}]`,
        p.age_proof
    );

    formData.append(
        `director_qual_proof[${index}]`,
        p.qual_proof
    );

    formData.append(
        `director_row_index[${index}]`,
        p.row_index
    );

});
        // If draft and basic checks failed → stop right here
        if (actionType === "draft" && !isValid) {
            return false;
        }

        const allowedTypessize = ["application/pdf"];
        const maxdocSize = 250 * 1024;

        const aadhaarInputFile = document.querySelector(
            'input[type="file"]#aadhaar_doc',
        );
        const aadhaarInputHidden = document.querySelector(
            'input[type="hidden"]#aadhaar_doc',
        );

        let aadhaarFilePresent = false;

        if (aadhaarInputHidden && aadhaarInputHidden.value.trim() !== "") {
            aadhaarFilePresent = true;
        }

        // Aadhaar file validation
        if (aadhaarInputFile && aadhaarInputFile.offsetParent !== null) {
            const file = aadhaarInputFile.files[0];

            if (file) {
                // Check file type and size
                if (!allowedTypessize.includes(file.type)) {
                    $(".aadhaar_doc_error").text("Only PDF files are allowed.");
                    isValid = false;

                    return false;
                } else if (file.size > maxdocSize) {
                    $(".aadhaar_doc_error").text(
                        "File size Permitted Only 5 to 250 KB",
                    );
                    isValid = false;

                    return false;
                } else {
                    $(".aadhaar_doc_error").text("");
                    aadhaarFilePresent = true;
                }
            }
        }

        // PAN

        const panInputFile = document.querySelector(
            'input[type="file"]#pancard_doc',
        );
        const panInputHidden = document.querySelector(
            'input[type="hidden"]#pancard_doc',
        );

        let panFilePresent = false;

        if (panInputHidden && panInputHidden.value.trim() !== "") {
            panFilePresent = true;
        }

        // Aadhaar file validation
        if (panInputFile && panInputFile.offsetParent !== null) {
            const file = panInputFile.files[0];

            if (file) {
                // Check file type and size
                if (!allowedTypessize.includes(file.type)) {
                    $("#pancard_doc_error").text("Only PDF files are allowed.");
                    isValid = false;

                    return false;
                } else if (file.size > maxdocSize) {
                    $("#pancard_doc_error").text(
                        "File size Permitted Only 5 to 250 KB",
                    );
                    isValid = false;

                    return false;
                } else {
                    $("#pancard_doc_error").text("");
                    panFilePresent = true;
                }
            }
        }

        const gstInputFile = document.querySelector('input[type="file"]#gst_doc');
        const gstInputHidden = document.querySelector(
            'input[type="hidden"]#gst_doc',
        );

        let gstFilePresent = false;

        if (gstInputHidden && gstInputHidden.value.trim() !== "") {
            gstFilePresent = true;
        }

        // Aadhaar file validation
        if (gstInputFile && gstInputFile.offsetParent !== null) {
            const file = gstInputFile.files[0];

            if (file) {
                // Check file type and size
                if (!allowedTypessize.includes(file.type)) {
                    $("#gst_doc_error").text("Only PDF files are allowed.");
                    isValid = false;

                    return false;
                } else if (file.size > maxdocSize) {
                    $("#gst_doc_error").text(
                        "File size Permitted Only 5 to 250 KB",
                    );
                    isValid = false;

                    return false;
                } else {
                    $("#gst_doc_error").text("");
                    panFilePresent = true;
                }
            }
        }

        // Clear errors on file change
        $("#aadhaar_doc").on("change", function () {
            $("#aadhaar_doc_error").text("");
        });

        $("#pancard_doc").on("change", function () {
            $("#pancard_doc_error").text("");
        });

        $("#gst_doc").on("change", function () {
            $("#gst_doc_error").text("");
        });

        if (isValiddraft) {
            if (actionType === "draft") {
                submitFormAFinal_return(formData, actionType);
                return;
            }
        }
        // -----------------------------------------

        let ownershipType = $("#ownership_type_select").val();

        // Validate ONLY if not draft
        if (ownershipType === "1") {
            $("#ownership_type_error").text("Please select an ownership type");

            $(".nav-item").each(function () {
                if ($(this).text().trim() === "Basic Details") {
                    $(this).addClass("tab-error-bg");
                    $(this).trigger("click");
                }
            });

            const ownershipNotice = document.querySelector(".text-red");
            if (ownershipNotice) {
                ownershipNotice.style.color = "red";
                ownershipNotice.style.fontWeight = "bold";
                ownershipNotice.scrollIntoView({
                    behavior: "smooth",
                    block: "center",
                });
            }
            // Smooth scroll to the input field
            document
                .getElementById("ownership_type_select")
                .scrollIntoView({ behavior: "smooth", block: "center" });
            isValid = false;
            return;
        } else {
            $("#ownership_type_error").text("");
        }

        // Clear error when user selects a valid option
        $("#ownership_type_select").on("change", function () {
            if ($(this).val() !== "0") {
                $("#ownership_type_error").text("");
            }
        });

        // --------------ownership doc error-----------------------
        function activateBasicDetailsTab() {
            $(".nav-item").each(function () {
                if ($(this).text().trim() === "Basic Details") {
                    $(this).addClass("tab-error-bg");
                    $(this).trigger("click");
                }
            });

            const ownershipNotice = document.querySelector(".text-red");
            if (ownershipNotice) {
                ownershipNotice.style.color = "red";
                ownershipNotice.style.fontWeight = "bold";
                ownershipNotice.scrollIntoView({
                    behavior: "smooth",
                    block: "center",
                });
            }
        }

        // Clear previous errors
        $("#partnership_deed_error").text("");
        $("#director_mom_error").text("");

        // Get file link container
        let ownershipFileLink = $(".file-link a").length; // check if any file link exists

        // ================= PARTNERSHIP =================
        if (ownershipType === "pt") {
            if (ownershipFileLink === 0) {
                activateBasicDetailsTab();

                $("#partnership_deed_error").text("Partnership Deed is required");

                document
                    .getElementById("partnershipdeed")
                    .scrollIntoView({ behavior: "smooth", block: "center" });

                isValid = false;
                return;
            }
        }

        // ================= PRIVATE / LTD =================
        else if (ownershipType === "pvt" || ownershipType === "ltd") {
            if (ownershipFileLink === 0) {
                activateBasicDetailsTab();

                $("#director_mom_error").text("Director MOM is required");

                document
                    .getElementById("directormom")
                    .scrollIntoView({ behavior: "smooth", block: "center" });

                isValid = false;
                return;
            }
        }

        // ---------------------ownership type validation------------------------------
        if (
            proprietor.length === 0 &&
            partners.length === 0 &&
            directors.length === 0
        ) {
            Swal.fire({
                icon: "error",
                width: 450,
                title: "Missing Details",
                text: "Please choose an ownership type and enter details for Proprietor, Partner, or Director in Basic Detail Section.",
            });

            $(".nav-item").each(function () {
                if ($(this).text().trim() === "Basic Details") {
                    $(this).addClass("tab-error-bg");
                    $(this).trigger("click"); // switch to Basic Details tab
                }
            });

            const ownershipNotice = document.querySelector(".text-red");
            if (ownershipNotice) {
                ownershipNotice.style.color = "red";
                ownershipNotice.style.fontWeight = "bold";
                ownershipNotice.scrollIntoView({
                    behavior: "smooth",
                    block: "center",
                });
            }

            return;
        }



        // ------------------ 3. Previous Contractor License ------------------
        let previousSelected = $(
            'input[name="previous_contractor_license"]:checked'
        ).val();

        if (!previousSelected) {

            $("#previous_contractor_license_error").text(
                "Select Yes or No for previous application."
            );

            isValid = false;

            showBasicDetailsTab();

        } else if (previousSelected === "yes") {

            let prevAppNo = $("#previous_application_number").val().trim();

            $("#previous_application_number").next(".error").remove();
            $("#previous_application_number_error").remove();

            if (prevAppNo === "") {

                $("#previous_application_number").after(
                    '<span class="error text-danger d-block">' +
                    'Previous Licence Number is required.' +
                    '</span>'
                );

                isValid = false;

                showBasicDetailsTab();

            } else if (!/^(EA|L)/i.test(prevAppNo)) {

                $("#previous_application_number").after(
                    '<span id="previous_application_number_error" class="error text-danger d-block">' +
                    'License number must start with "EA" or "L".' +
                    '</span>'
                );

                $("#previous_application_number").addClass("input-error");

                isValid = false;

                showBasicDetailsTab();

                document
                    .getElementById("previous_application_number")
                    .scrollIntoView({
                        behavior: "smooth",
                        block: "center"
                    });

                return;
            }

            // First Issue
            let firstIssue = $("#previous_validity_first_issue").val().trim();

            $("#previous_validity_first_issue").next(".error").remove();

            if (firstIssue === "") {

                $("#previous_validity_first_issue").after(
                    '<span class="error text-danger d-block">' +
                    'Licence Date of First Issue is required.' +
                    '</span>'
                );

                isValid = false;

                showBasicDetailsTab();
            }

            // Validity From
            let validityFrom = $("#previous_validity_from").val().trim();

            $("#previous_validity_from").next(".error").remove();

            if (validityFrom === "") {

                $("#previous_validity_from").after(
                    '<span class="error text-danger d-block">' +
                    'Licence Validity From is required.' +
                    '</span>'
                );

                isValid = false;

                showBasicDetailsTab();
            }

            // Validity To
            let validityTo = $("#previous_validity_to").val().trim();

            $("#previous_validity_to").next(".error").remove();

            if (validityTo === "") {

                $("#previous_validity_to").after(
                    '<span class="error text-danger d-block">' +
                    'Licence Validity To is required.' +
                    '</span>'
                );

                isValid = false;

                showBasicDetailsTab();
            }
        }

        $('input[name="previous_contractor_license"]').on("change", function () {
            $("#previous_contractor_license_error").text("");
        });

        $("#previous_application_number").on("keyup", function () {
            $(this).next(".error").remove();
            $("#previous_application_number_error").remove();
            $(this).removeClass("input-error");
        });

        $("#previous_validity_first_issue").on("change", function () {
            $(this).next(".error").remove();
        });

        $("#previous_validity_from").on("change", function () {
            $(this).next(".error").remove();
        });

        $("#previous_validity_to").on("change", function () {
            $(this).next(".error").remove();
        });

        function showBasicDetailsTab() {
            $(".nav-item").each(function () {

                if ($(this).text().trim() === "Basic Details") {

                    $(this).addClass("tab-error-bg");

                    $(this).trigger("click");

                    return false;
                }

            });
        }
        // ======================================================
        // 5A STAFF QC/QSC VALIDATION - FIRST PRIORITY
        // ======================================================

        // ======================================================
        // QC / QSC STAFF VALIDATION
        // ======================================================

      
    let qcStaffRecords = [];

    // ==========================================================
    // FUNCTION: SHOW ERROR UNDER QC/QSC TABLE ROWS
    // ==========================================================

        function showQCStaffError(staff, message) {

            // alert(staff);

            // Remove previous error row
            $("#qc_staff_error_row").remove();

            let $errorRow = $("<tr>", {
                id: "qc_staff_error_row",
                class: "qc-staff-age-error"
            });

            let $errorCell = $("<td>", {
                colspan: 8,
                class: "text-danger fw-bold"
            });

            // alert(staff.staff_cc_no);

            let details = `
                <div class="mb-1 text-center">
                    <strong>CC Number:</strong> ${escapeHtml(staff.staff_cc_no)}
                
                    <strong>Date of First Issue:</strong> ${escapeHtml(staff.staff_cc_first_issue)}
               
                    <strong>Validity From:</strong> ${escapeHtml(staff.staff_cc_validity_from)}
                
                    <strong>Validity To:</strong> ${escapeHtml(staff.staff_cc_validity_to)}
                </div>
                <div class="text-danger fw-bold mt-2 text-center">
                    ${escapeHtml(message)}
                </div>
            `;

            $errorCell.html(details);
            $errorRow.append($errorCell);

            $("#staffqc-records").append($errorRow);

            $("#qc-staff-table").addClass("qc-table-error");
        }

        function escapeHtml(value) {
            return $("<div>").text(value || "-").html();
        }

    // ==========================================================
    // GET ALL QC / QSC STAFF ROWS
    // ==========================================================

    $("#staffqc-records tr.staffqc-record").each(function (index) {

        let $tr = $(this);

        // CATEGORY
        let category = $tr
            .find('input[name="staffqc_category[]"]')
            .val();

        // FALLBACK
        if (!category) {
            category = $tr
                .find('input[name^="staffqc_category["]')
                .val();
        }

        if (!category) {
            category = $tr
                .find(".staffqc_category")
                .val();
        }

        if (!category) {
            category = $tr.find("td:eq(1)").text().trim();
        }

        category = String(category || "")
            .trim()
            .toUpperCase();


        // ONLY QC / QSC
        if (category !== "QC" && category !== "QSC") {
            return;
        }


        // CREATE RECORD
        let record = {

            id:
                $tr.attr("data-id") ||
                $tr.data("id") ||
                null,

            staffqc_category: category,

            // CERTIFICATE HOLDER NAME
            certificate_holder_name:
                $tr.find('input[name="certificate_holder_name[]"]').val()
                ||
                $tr.find('input[name^="certificate_holder_name["]').val()
                ||
                $tr.find(".certificate_holder_name").val()
                ||
                $tr.find(".certificate-holder-name").text().trim()
                ||
                $tr.find("td:eq(2)").text().trim()
                ||
                "",

            // CERTIFICATE NUMBER
            staff_cc_no:
                $tr.find('input[name="staff_cc_no[]"]').val()
                ||
                $tr.find('input[name^="staff_cc_no["]').val()
                ||
                $tr.find(".staff_cc_no").val()
                ||
                $tr.find(".cc_number").val()
                ||
                "",

           // FIRST ISSUE
            staff_cc_first_issue:
                $tr.find('input[name="staff_cc_first_issue[]"]').val()
                ||
                $tr.find('input[name^="staff_cc_first_issue["]').val()
                ||
                $tr.find(".staff_cc_first_issue").val()
                ||
                $tr.find(".cc_firstissue").val()
                ||
                $tr.find(".qc-first-issue").val()
                ||
                "",

            // VALIDITY FROM
            staff_cc_validity_from:
                $tr.find('input[name="staff_cc_validity_from[]"]').val()
                ||
                $tr.find('input[name^="staff_cc_validity_from["]').val()
                ||
                $tr.find(".staff_cc_validity_from").val()
                ||
                $tr.find(".cc_validity_from").val()
                ||
                $tr.find(".qc-validity-from").val()
                ||
                "",

            // VALIDITY TO
            staff_cc_validity_to:
                $tr.find('input[name="staff_cc_validity_to[]"]').val()
                ||
                $tr.find('input[name^="staff_cc_validity_to["]').val()
                ||
                $tr.find(".staff_cc_validity_to").val()
                ||
                $tr.find(".cc_validity_to").val()
                ||
                $tr.find(".qc-validity-to").val()
                ||
                "",

            // APP DOCUMENT
            app_doc:
                $tr.find('input[name="app_doc[]"]').val()
                ||
                $tr.find('input[name^="app_doc["]').val()
                ||
                "",

            // CONSENT DOCUMENT
            cons_doc:
                $tr.find('input[name="cons_doc[]"]').val()
                ||
                $tr.find('input[name^="cons_doc["]').val()
                ||
                "",

            // ROW INDEX
            row_index:
                $tr.attr("data-row-index")
                ||
                $tr.data("row-index")
                ||
                $tr.find('input[name="row_index[]"]').val()
                ||
                ""

        };


        // ADD RECORD
        qcStaffRecords.push(record);

    });


    // ==========================================================
    // MINIMUM ONE QC / QSC
    // ==========================================================

    // alert(qcStaffRecords.length);

    if (qcStaffRecords.length === 0) {

        isValid = false;

        $("#qc-staff-table").addClass("qc-table-error");

        Swal.fire({
            icon: "warning",
            title: "Staff Details Required",
            text: "Please enter minimum one QC/QSC staff.",
            confirmButtonText: "OK",
            width: 450
        });

        $(".nav-item").each(function () {

            if ($(this).text().trim().includes("Staff & Bank Details")) {

                $(this).addClass("tab-error-bg");
                $(this).trigger("click");

                return false;
            }

        });

        return false;
    }


    // ==========================================================
    // QC/QSC EXISTS
    // ==========================================================

    $("#qc_staff_error_row").remove();

    $("#qc-staff-table").removeClass("qc-table-error");

    $(".nav-item").each(function () {

        if ($(this).text().trim().includes("Staff & Bank Details")) {

            $(this).removeClass("tab-error-bg");

            return false;
        }

    });


    // ==========================================================
    // STEP 1: VALIDATE REQUIRED CERTIFICATE VALUES
    // ==========================================================
// alert(qcStaffRecords.length);
    for (let i = 0; i < qcStaffRecords.length; i++) {
        let staff = qcStaffRecords[i];
        // alert(staff.staff_cc_validity_to);

        if (
            !staff.staff_cc_no ||
            !staff.staff_cc_first_issue ||
            !staff.staff_cc_validity_from ||
            !staff.staff_cc_validity_to
        ) {

            isValid = false;

            showQCStaffError(
                "Please provide all certificate details for QC/QSC staff at row " + (i + 1) + "."
            );

            $(".nav-item").each(function () {

                if ($(this).text().trim().includes("Staff & Bank Details")) {

                    $(this).addClass("tab-error-bg");
                    $(this).trigger("click");

                    return false;
                }

            });

            return false;
        }

    }


    // ==========================================================
    // STEP 2: CHECK APPLICANT AGE FOR ALL QC / QSC STAFF
    // ==========================================================

    try {

        $("#qc_staff_error_row").remove();

        // SEQUENTIAL CHECK - STOP IMMEDIATELY WHEN AGE >= 80

        for (let i = 0; i < qcStaffRecords.length; i++) {

            let staff = qcStaffRecords[i];

            console.log("Checking QC/QSC Staff Row:", i + 1);

            let response;

            try {

                response = await $.ajax({

                    url: BASE_URL + "/check-qc-staff-age",

                    type: "POST",

                    dataType: "json",

                    data: {

                        _token: $('meta[name="csrf-token"]').attr("content"),

                        staff_cc_no: staff.staff_cc_no,

                        staffqc_category: staff.staffqc_category

                    }

                });

            } catch (xhr) {

                isValid = false;

                let errorMessage =
                    xhr.responseJSON?.message ||
                    "Unable to verify applicant age for staff row " + (i + 1) + ".";

                showQCStaffError(errorMessage);

                $(".nav-item").each(function () {

                    if ($(this).text().trim().includes("Staff & Bank Details")) {

                        $(this).addClass("tab-error-bg");
                        $(this).trigger("click");

                        return false;
                    }

                });

                Swal.fire({
                    icon: "warning",
                    title: "Age Verification Failed",
                    text: errorMessage,
                    confirmButtonText: "OK"
                });

                // STOP COMPLETE FORM SUBMISSION
                return false;
            }


            // ==================================================
            // APPLICANT AGE 80 OR ABOVE
            // ==================================================

            if (response.status === true && response.eligible === false) {

                        isValid = false;

                        let errorMessage = response.message ||
                            "Applicant aged 80 or above is not eligible to apply.";

                        showQCStaffError(staff, errorMessage);

                          $(".nav-item").each(function () {

                                if ($(this).text().trim().includes("Staff & Bank Details")) {

                                    $(this).addClass("tab-error-bg");
                                    $(this).trigger("click");

                                    return false;
                                }

                            });

                        // Swal.fire({
                        //     icon: "warning",
                        //     title: "Age Validation Failed",
                        //     text: errorMessage,
                        //     confirmButtonText: "OK"
                        // });

                        return false;
                    }


            // INVALID SERVER RESPONSE
            if (response.status !== true || response.eligible !== true) {

                isValid = false;

                let errorMessage =
                    response.message ||
                    "Unable to verify applicant age for row " + (i + 1) + ".";

                showQCStaffError(errorMessage);

                Swal.fire({
                    icon: "warning",
                    title: "Age Verification Failed",
                    text: errorMessage,
                    confirmButtonText: "OK"
                });

                return false;
            }


            // SUCCESS
            console.log(
                "QC/QSC Staff Row:",
                i + 1,
                "Applicant Age:",
                response.age
            );

        }


        // ==========================================================
        // STEP 3: ALL QC/QSC STAFF ARE ELIGIBLE
        // ==========================================================

        console.log("All QC/QSC applicants are eligible.");

        $("#qc_staff_error_row").remove();

        $("#qc-staff-table").removeClass("qc-table-error");


        // ==========================================================
        // STEP 4: ADD QC RECORDS TO FORMDATA
        // ==========================================================

        formData.set(
            "qc_staff_records",
            JSON.stringify(qcStaffRecords)
        );

    }catch (error) {

        isValid = false;

        let errorMessage = "Unable to verify QC/QSC staff age. Please try again.";

        showQCStaffError(errorMessage);

        console.error("QC/QSC AGE CHECK ERROR:", error);

      

        return false;
    }
        // ======================================================
        // STAFF B VALIDATION - SECOND PRIORITY
        // FIRST 2 STAFF MUST BE CATEGORY B
        // ALL CERTIFICATE FIELDS ARE MANDATORY
        // ======================================================


        // ======================================================
        // MANDATORY STAFF VALIDATION
        // ======================================================

        let $mandatoryStaffRows =
            $("#staff-container tr.staff-fields");

        let mandatoryStaffRowCount =
            $mandatoryStaffRows.length;

        $("#staff-container .staff-validation-error").remove();

        let staffValidationPassed = true;


        // ======================================================
        // CHECK MINIMUM 2 STAFF
        // ======================================================

        if (mandatoryStaffRowCount < 2) {

            isValid = false;
            staffValidationPassed = false;

            Swal.fire({
                icon: "warning",
                title: "Staff Details Required",
                text: "Minimum 2 B staff members are mandatory.",
                confirmButtonText: "OK",
                width: 450
            });


            // Open Staff & Bank Details tab
            $(".nav-item").each(function () {

                if (
                    $(this)
                        .text()
                        .trim()
                        .includes("Staff & Bank Details")
                ) {

                    $(this).addClass("tab-error-bg");

                    $(this).trigger("click");

                    return false;
                }
            });


            $("#staff-container").after(

                '<span class="staff-validation-error error text-danger d-block">' +
                'Minimum 2 B staff members are mandatory.' +
                '</span>'
            );


            return;
        }


        // ======================================================
        // CLEAR PREVIOUS STAFF VALIDATION ERRORS
        // ======================================================

        $(".staff-validation-error").remove();


        // ======================================================
        // VALIDATE STAFF
        // ======================================================

        let staffValidationRequests = [];

        let staffBasicValidationPassed = true;


        // ======================================================
        // GLOBAL DUPLICATE CERTIFICATE NUMBER CHECK
        // B / C / QC / QSC
        // ======================================================

        let allStaffCCNumbers = {};


        // ======================================================
        // 1. COLLECT B / C CERTIFICATE NUMBERS
        // ======================================================

        $mandatoryStaffRows.each(function (index) {

            let $row = $(this);


            // ==================================================
            // CATEGORY
            // ==================================================

            let category = (
                $row.find(".staff_category").val() || ""
            ).trim().toUpperCase();


            // First 2 rows are mandatory B
            if (index < 2) {
                category = "B";
            }


            // ==================================================
            // OTHERS
            // No certificate number validation
            // ==================================================

            if (category === "OTHERS") {
                return;
            }


            // ==================================================
            // ONLY B / C
            // ==================================================

            if (category !== "B" && category !== "C") {
                return;
            }


            // ==================================================
            // CERTIFICATE NUMBER
            // ==================================================

            let ccNumber = (
                $row.find(".cc_number").val() || ""
            ).trim();


            // Empty value handled by normal required validation
            if (ccNumber === "") {
                return;
            }


            // Normalize for duplicate comparison
            let normalizedCC = ccNumber.toUpperCase();


            // ==================================================
            // CREATE ARRAY
            // ==================================================

            if (!allStaffCCNumbers[normalizedCC]) {
                allStaffCCNumbers[normalizedCC] = [];
            }


            // ==================================================
            // STORE B / C RECORD
            // ==================================================

            allStaffCCNumbers[normalizedCC].push({

                type: "mandatory",

                row: $row,

                category: category,

                ccNumber: ccNumber

            });

        });


        // ======================================================
        // 2. COLLECT QC / QSC CERTIFICATE NUMBERS
        // ======================================================

        $("#staffqc-records tr.staffqc-record").each(function (index) {

            let $tr = $(this);


            // ==================================================
            // CATEGORY
            // ==================================================

            let category =
                $tr.find('input[name="staffqc_category[]"]').val()
                ||
                $tr.find('input[name^="staffqc_category["]').val()
                ||
                $tr.find(".staffqc_category").val()
                ||
                $tr.find("td:eq(1)").text().trim()
                ||
                "";


            category = String(category)
                .trim()
                .toUpperCase();


            // ==================================================
            // ONLY QC / QSC
            // ==================================================

            if (category !== "QC" && category !== "QSC") {
                return;
            }


            // ==================================================
            // CERTIFICATE NUMBER
            // ==================================================

            // let ccNumber =
            //     $tr.find('input[name="staff_cc_no[]"]').val()
            //     ||
            //     $tr.find('input[name^="staff_cc_no["]').val()
            //     ||
            //     $tr.find(".staff_cc_no").val()
            //     ||
            //     $tr.find(".cc_number").val()
            //     ||
            //     $tr.find("td:eq(3)").text().trim()
            //     ||
            //     "";


            // ccNumber = String(ccNumber).trim();

            let ccNumber = String(
                $tr.find('input[name="staff_cc_no[]"]').first().val() ||
                $tr.find(".staff_cc_no").val() ||
                $tr.find(".cc_number").val() ||
                $tr.find("td:eq(2)").text().trim() ||
                ""
            ).trim();


            // Empty value
            if (ccNumber === "") {
                return;
            }


            // Normalize for duplicate comparison
            let normalizedCC = ccNumber.toUpperCase();


            // ==================================================
            // CREATE ARRAY
            // ==================================================

            if (!allStaffCCNumbers[normalizedCC]) {
                allStaffCCNumbers[normalizedCC] = [];
            }


            // ==================================================
            // STORE QC / QSC RECORD
            // ==================================================

            allStaffCCNumbers[normalizedCC].push({

                type: "qc",

                row: $tr,

                category: category,

                ccNumber: ccNumber

            });

        });


        // ======================================================
        // 3. CHECK DUPLICATE CERTIFICATE NUMBERS
        // ======================================================

        let duplicateStaffCCFound = false;


        Object.keys(allStaffCCNumbers).forEach(function (normalizedCC) {

            let records =
                allStaffCCNumbers[normalizedCC];


            // ==================================================
            // MORE THAN ONE = DUPLICATE
            // ==================================================

            if (records.length > 1) {

                duplicateStaffCCFound = true;


                // ==================================================
                // SHOW ERROR IN EVERY DUPLICATE RECORD
                // ==================================================

                records.forEach(function (record) {

                    let $row = record.row;


                    // ==================================================
                    // NORMAL B / C STAFF
                    // ==================================================

                    if (record.type === "mandatory") {

                        $row
                            .find(".duplicate-cc-error")
                            .remove();


                        let $ccField =
                            $row.find(".cc_number").first();


                        if ($ccField.length) {

                            $ccField.after(

                                '<span class="duplicate-cc-error staff-validation-error error text-danger d-block">' +
                                'Duplicate Certificate Number. This certificate number is already used in another staff row.' +
                                '</span>'

                            );

                        }

                    }


                    // ==================================================
                    // QC / QSC STAFF
                    // ==================================================

                    if (record.type === "qc") {

                        $row
                            .find(".duplicate-cc-error")
                            .remove();


                        let $ccField =
                            $row.find(
                                'input[name="staff_cc_no[]"],' +
                                'input[name^="staff_cc_no["],' +
                                '.staff_cc_no,' +
                                '.cc_number'
                            ).first();


                        if ($ccField.length) {

                            $ccField.after(

                                '<span class="duplicate-cc-error staff-validation-error error text-danger d-block">' +
                                'Duplicate Certificate Number. This certificate number is already used in another staff row.' +
                                '</span>'

                            );

                        } else {

                            // Fallback if certificate number is table text

                            $row
                                .find("td:eq(3)")
                                .append(

                                    '<span class="duplicate-cc-error staff-validation-error error text-danger d-block">' +
                                    'Duplicate Certificate Number. This certificate number is already used in another staff row.' +
                                    '</span>'

                                );

                        }

                    }

                });

            }

        });


        // ======================================================
        // DUPLICATE CERTIFICATE VALIDATION FAILED
        // ======================================================

        if (duplicateStaffCCFound) {

            isValid = false;

            staffBasicValidationPassed = false;


            Swal.fire({
                icon: "warning",
                title: "Duplicate Certificate Number",
                text: "The same certificate number cannot be used for multiple staff members.",
                confirmButtonText: "OK",
                width: 500
            });


            // ==================================================
            // OPEN STAFF & BANK DETAILS TAB
            // ==================================================

            $(".nav-item").each(function () {

                if (
                    $(this)
                        .text()
                        .trim()
                        .includes("Staff & Bank Details")
                ) {

                    $(this).addClass("tab-error-bg");

                    $(this).trigger("click");

                    return false;
                }

            });


            // ==================================================
            // SCROLL TO STAFF TABLE
            // ==================================================

            setTimeout(function () {

                if ($("#staff-table").length) {

                    $("#staff-table")[0].scrollIntoView({

                        behavior: "smooth",

                        block: "center"

                    });

                }

            }, 300);


            // VERY IMPORTANT
            return;
        }


        // ======================================================
        // VALIDATE ALL STAFF ROWS
        // B + C = CERTIFICATE VALIDATION
        // OTHERS = SKIP CERTIFICATE VALIDATION
        // ======================================================

        $mandatoryStaffRows.each(function (index) {

            let $row = $(this);


            // ==================================================
            // CATEGORY
            // ==================================================

            let category =
                ($row.find(".staff_category").val() || "")
                    .trim();


            // First 2 rows are mandatory B
            if (index < 2) {
                category = "B";
            }


            // ==================================================
            // OTHERS
            // No certificate validation required
            // ==================================================

            if (category === "OTHERS") {

                return;
            }


            // ==================================================
            // ONLY B AND C REQUIRE CERTIFICATE DETAILS
            // ==================================================

            if (
                category !== "B" &&
                category !== "C"
            ) {

                staffBasicValidationPassed = false;


                $row.find(".staff_category").after(

                    '<span class="staff-validation-error error text-danger d-block">' +
                    'Please select a valid staff category.' +
                    '</span>'

                );


                return;
            }


            // ==================================================
            // CERTIFICATE NUMBER
            // ==================================================

            let ccNumber =
                ($row.find(".cc_number").val() || "")
                    .trim();


            // ==================================================
            // CERTIFICATE HOLDER NAME
            // ==================================================

            let ccName =
                (
                    $row.find(
                        ".certificate_holder_name_others"
                    ).val() || ""
                ).trim();


            // ==================================================
            // FIRST ISSUE
            // ==================================================

            let firstIssue =
                (
                    $row.find(".cc_firstissue").val() || ""
                ).trim();


            // ==================================================
            // VALIDITY FROM
            // ==================================================

            let validityFrom =
                (
                    $row.find(".cc_validity_from").val() || ""
                ).trim();


            // ==================================================
            // VALIDITY TO
            // ==================================================

            let validityTo =
                (
                    $row.find(".cc_validity_to").val() || ""
                ).trim();



            // ==================================================
            // CERTIFICATE NUMBER REQUIRED
            // ==================================================

            if (ccNumber === "") {

                staffBasicValidationPassed = false;


                $row.find(".cc_number").after(

                    '<span class="staff-validation-error error text-danger d-block">' +
                    'Certificate Number is required.' +
                    '</span>'

                );


                return;
            }


            // ==================================================
            // FIRST ISSUE REQUIRED
            // ==================================================

            if (firstIssue === "") {

                staffBasicValidationPassed = false;


                $row.find(".cc_firstissue").after(

                    '<span class="staff-validation-error error text-danger d-block">' +
                    'Certificate First Issue is required.' +
                    '</span>'

                );


                return;
            }


            // ==================================================
            // VALIDITY FROM REQUIRED
            // ==================================================

            if (validityFrom === "") {

                staffBasicValidationPassed = false;


                $row.find(".cc_validity_from").after(

                    '<span class="staff-validation-error error text-danger d-block">' +
                    'Certificate Validity From is required.' +
                    '</span>'

                );


                return;
            }


            // ==================================================
            // VALIDITY TO REQUIRED
            // ==================================================

            if (validityTo === "") {

                staffBasicValidationPassed = false;


                $row.find(".cc_validity_to").after(

                    '<span class="staff-validation-error error text-danger d-block">' +
                    'Certificate Validity To is required.' +
                    '</span>'

                );


                return;
            }


            let holderName = (
                $row.find(".certificate_holder_name_others").val() || ""
            ).trim();

            let $holderColumn = $row.find(".certificate-holder-column");
            let $verifyButton = $row.find(".verify-otherstaff");

            // If the holder name is already displayed, remove the error
            let displayedHolderName = (
                $row.find(".certificate-holder").text() || ""
            ).trim();

            if (holderName !== "" || displayedHolderName !== "") {
                $holderColumn.find(".holder-name-error").remove();
                $verifyButton.removeClass("btn-danger");
            } else {
                $holderColumn.find(".holder-name-error").remove();

                staffBasicValidationPassed = false;

                $holderColumn.append(
                    '<span class="holder-name-error text-danger d-block mt-1">' +
                    'Certificate holder name is missing. Please verify first.' +
                    '</span>'
                );

                $verifyButton.addClass("btn-danger");

                return;
            }

            $holderColumn.find(".holder-name-error").remove();
            $verifyButton.removeClass("btn-danger");

            // Holder name exists: remove Verify button highlight
            $verifyButton.removeClass("btn-danger");


            // ==================================================
            // SEND B / C CERTIFICATE TO CONTROLLER
            // ==================================================

            let request = validateStaffCertificate(

                category,

                ccNumber,

                firstIssue,

                validityFrom,

                validityTo,
                license_number,
                appl_type

            ).then(function (response) {

                // ==================================================
                // CERTIFICATE VALIDATION FAILED
                // ==================================================

                if (response.status !== true) {

                    staffValidationPassed = false;


                    $row.find(".cc_number").after(

                        '<span class="staff-validation-error error text-danger d-block">' +
                        (
                            response.message ||
                            "Certificate validation failed."
                        ) +
                        '</span>'

                    );


                    return false;
                }


                // /check-cc-certificate confirms the certificate only.
                // It does not return a holder name, so keep the name
                // already set by Verify.
                let returnedHolderName = (
                    response.certificate_holder_name_others || ""
                ).trim();

                if (returnedHolderName !== "") {

                    $row.find(".certificate-holder")

                        .text(returnedHolderName)

                        .removeClass("text-danger")

                        .addClass("text-success");


                    $row.find(".certificate_holder_name_others")
                        .val(returnedHolderName);

                }
                return true;
            }).catch(function (xhr) {


                staffValidationPassed = false;


                $row.find(".cc_number").after(

                    '<span class="staff-validation-error error text-danger d-block">' +
                    'Unable to verify certificate. Please try again.' +
                    '</span>'

                );


                return false;

            });


            staffValidationRequests.push(request);

        });

        // ======================================================
        // BASIC VALIDATION FAILED
        // ======================================================

        if (!staffBasicValidationPassed) {

            isValid = false;

            Swal.fire({

                icon: "warning",

                title: "Staff Details Incomplete",

                text: "Please complete all mandatory staff certificate details.",

                confirmButtonText: "OK",

                width: 500

            });


            $(".nav-item").each(function () {

                if (
                    $(this)
                        .text()
                        .trim()
                        .includes("Staff & Bank Details")
                ) {

                    $(this).addClass("tab-error-bg");

                    $(this).trigger("click");

                    return false;
                }

            });


            setTimeout(function () {

                if ($("#staff-table").length) {

                    $("#staff-table")[0].scrollIntoView({

                        behavior: "smooth",

                        block: "center"

                    });

                }

            }, 300);


            return;
        }


        // ======================================================
        // WAIT FOR ALL B + C CERTIFICATE CHECKS
        // ======================================================

        let results = await Promise.all(
            staffValidationRequests
        );


        // ======================================================
        // CHECK ALL CERTIFICATES
        // ======================================================

        let allCertificatesValid =
            results.every(function (result) {

                return result === true;

            });


        // ======================================================
        // CERTIFICATE VALIDATION FAILED
        // ======================================================

        if (!allCertificatesValid) {

            isValid = false;



            Swal.fire({

                icon: "warning",

                title: "Invalid Staff Certificate",

                text: "Please correct the invalid B/C staff certificate details.",

                confirmButtonText: "OK",

                width: 500

            });


            $(".nav-item").each(function () {

                if (
                    $(this)
                        .text()
                        .trim()
                        .includes("Staff & Bank Details")
                ) {

                    $(this).addClass("tab-error-bg");

                    $(this).trigger("click");

                    return false;
                }

            });


            setTimeout(function () {

                if ($("#staff-table").length) {

                    $("#staff-table")[0].scrollIntoView({

                        behavior: "smooth",

                        block: "center"

                    });

                }

            }, 300);


            // VERY IMPORTANT
            return false;
        }
        // ======================================================
        // CLEAR STAFF ERRORS WHEN USER CHANGES/ENTERS DATA
        // ======================================================

        $(document).on("input change", "#staff-container .cc_number", function () {

            $(this)
                .siblings(".staff-validation-error")
                .remove();

        });

        $(document).on("input change", "#staff-container .cc_firstissue", function () {

            $(this)
                .siblings(".staff-validation-error")
                .remove();

        });

        $(document).on("input change", "#staff-container .cc_validity_from", function () {

            $(this)
                .siblings(".staff-validation-error")
                .remove();

        });

        $(document).on("input change", "#staff-container .cc_validity_to", function () {

            $(this)
                .siblings(".staff-validation-error")
                .remove();

        });

        $(document).on("change", "#staff-container .staff_category", function () {

            $(this)
                .siblings(".staff-validation-error")
                .remove();

        });
        // ---------------- 7 Bank------------------------

        let bankAddress = $("textarea[name='bank_address']").val().trim();
        let bankAmount = $("#bank_amount").val().trim();
        let bankValidity = $("input[name='bank_validity']").val().trim();

        // if (bankAddress === "") {
        //     $("#bank_address_error").text("Bank name and address is required.");

        //      $(".nav-item").each(function () {
        //         if ($(this).text().trim() === "Staff & Bank Details") {
        //             $(this).addClass("tab-error-bg");
        //             $(this).trigger("click"); // switch to Basic Details tab
        //         }
        //     });

        //     const ownershipNotice = document.querySelector('.text-red');
        //     if (ownershipNotice) {
        //         ownershipNotice.style.color = 'red';
        //         ownershipNotice.style.fontWeight = 'bold';
        //         ownershipNotice.scrollIntoView({ behavior: 'smooth', block: 'center' });
        //     }

        //     return;

        //     isValid = false;
        // }
        function checkBankValidity(bankValidityValue) {
            let isValid = true;

            $.ajax({
                url: BASE_URL + "/checkBankValidity",
                type: "POST",
                async: false,
                data: {
                    _token: $('meta[name="csrf-token"]').attr("content"),
                    bank_validity: bankValidityValue,
                },
                success: function (res) {
                    if (res.status === "invalid_bank") {
                        $("#bank_validity_error").text(res.msg);
                        isValid = false;
                    } else {
                        $("#bank_validity_error").text("");
                    }
                },
            });

            return isValid;
        }

        if (
            bankValidity === "" ||
            bankAmount === "" ||
            Number(bankAmount) <= 10 ||
            bankAddress === ""
        ) {

            if (bankValidity === "") {
                $("#bank_validity_error").text("Validity period is required.");
            }

            if (bankAmount === "") {
                $("#bank_amount_error").text("Amount is required.");
            } else if (Number(bankAmount) <= 10) {
                $("#bank_amount_error").text("Amount must be greater than 10.");
            }

            if (bankAddress === "") {
                $("#bank_address_error").text("Bank name and address is required.");
            }

            $(".nav-item").each(function () {
                if ($(this).text().trim() === "Staff & Bank Details") {
                    $(this).addClass("tab-error-bg");
                    $(this).trigger("click");
                }
            });

            const ownershipNotice = document.querySelector(".text-red");

            if (ownershipNotice) {
                ownershipNotice.style.color = "red";
                ownershipNotice.style.fontWeight = "bold";
                ownershipNotice.scrollIntoView({
                    behavior: "smooth",
                    block: "center",
                });
            }

            isValid = false;
            return;
        }

        let hasUploadedFile = $("#bank_doc_section .file-link a").length > 0;

        if (!hasUploadedFile) {


            $("#bank_doc_error").text("Bank Solvency Document must be uploaded.");

            $(".nav-item").each(function () {
                if ($(this).text().trim() === "Staff & Bank Details") {
                    $(this).addClass("tab-error-bg");
                    $(this).trigger("click");
                }
            });

            document.getElementById("bank_doc_input").scrollIntoView({
                behavior: "smooth",
                block: "center",
            });

            return;
            isValid = false;
        }

        // if (bankAmount === "") {
        //     $("#bank_amount_error").text("Amount is required.");
        //     isValid = false;
        // }

        // Clear bank_address error on typing
        $("textarea[name='bank_address']").on("keyup", function () {
            if ($(this).val().trim() !== "") {
                $("#bank_address_error").text("");
            }
        });

        // Clear bank_validity error on typing
        $("input[name='bank_validity']").on("keyup change", function () {
            if ($(this).val().trim() !== "") {
                $("#bank_validity_error").text("");
            }
        });

        // Clear bank_amount error on typing
        $("#bank_amount").on("keyup change", function () {
            if ($(this).val().trim() !== "") {
                $("#bank_amount_error").text("");
            }
        });

        // =====================================================
        // 8. SIGNATORY
        // =====================================================
        // AUTHORITY / SIGNATORY VALIDATION
        // =====================================================

        $("#authority-names-table .authority-field-error").remove();

        let authorityRows = $("#authority-names-table tbody tr");

        authorityRows.each(function (index) {

            let row = $(this);

            let nameInput = row.find(
                "input[name='name_of_authorised_to_sign[]']"
            );

            let ageInput = row.find(
                "input[name='age_of_authorised_to_sign[]']"
            );

            let qualificationInput = row.find(
                "input[name='qualification_of_authorised_to_sign[]']"
            );

            let designationInput = row.find(
                "input[name='designation_of_authorised_to_sign[]']"
            );

            let specimenInput = row.find(
                "input[name='specimen_sign[]'], input[name='specimen_sign']"
            );

            let name = nameInput.val()
                ? nameInput.val().trim()
                : "";

            // =================================================
            // Only validate the row if NAME is entered
            // =================================================

            if (name !== "") {

                let age = ageInput.val()
                    ? ageInput.val().trim()
                    : "";

                let qualification = qualificationInput.val()
                    ? qualificationInput.val().trim()
                    : "";

                let designation = designationInput.val()
                    ? designationInput.val().trim()
                    : "";

                // =================================================
                // NAME
                // =================================================

                if (name === "") {

                    nameInput.after(
                        '<span class="text-danger authority-field-error">' +
                        'Name of authorised signatory is required.' +
                        '</span>'
                    );

                    isValid = false;
                }

                // =================================================
                // AGE
                // =================================================

                if (age === "") {

                    ageInput.after(
                        '<span class="text-danger authority-field-error">' +
                        'Age of authorised signatory is required.' +
                        '</span>'
                    );

                    isValid = false;

                } else if (parseInt(age) < 15 || parseInt(age) > 70) {

                    ageInput.after(
                        '<span class="text-danger authority-field-error">' +
                        'Age must be between 15 and 70.' +
                        '</span>'
                    );

                    isValid = false;
                }

                // =================================================
                // QUALIFICATION
                // =================================================

                if (qualification === "") {

                    qualificationInput.after(
                        '<span class="text-danger authority-field-error">' +
                        'Qualification is required.' +
                        '</span>'
                    );

                    isValid = false;
                }

                // =================================================
                // DESIGNATION
                // =================================================

                if (designation === "") {

                    designationInput.after(
                        '<span class="text-danger authority-field-error">' +
                        'Designation is required.' +
                        '</span>'
                    );

                    isValid = false;
                }

                // =================================================
                // SPECIMEN SIGNATURE UPLOAD
                // =================================================

                let hasSpecimenFile = row.find(
                    ".file-link a"
                ).length > 0;

                if (!hasSpecimenFile) {

                    // Prevent duplicate error
                    row.find(".specimen-sign-error").remove();

                    specimenInput.after(
                        '<span class="text-danger authority-field-error specimen-sign-error">' +
                        'Specimen signature must be uploaded.' +
                        '</span>'
                    );

                    isValid = false;
                }
            }
        });


        // =====================================================
        // IF AUTHORITY / SIGNATORY VALIDATION FAILED
        // =====================================================

        if (!isValid) {

            $(".nav-item").each(function () {

                if ($(this).text().trim() === "Staff & Bank Details") {

                    $(this).addClass("tab-error-bg");
                    $(this).trigger("click");
                }
            });

            const authorityError = document.querySelector(
                "#authority-names-table .authority-field-error"
            );

            if (authorityError) {

                authorityError.scrollIntoView({
                    behavior: "smooth",
                    block: "center"
                });
            }

            return;
        }


        // -----------------Address proof------------------------------

        let addressValid = true;

        // 1️⃣ Type Validation
        let typeDoc = $("#type_doc").val();

        if (!typeDoc) {
            $("#type_error").text("Please select Address Proof Type");
            addressValid = false;
        } else {
            $("#type_error").text("");
        }

        // 2️⃣ Address Proof Number Validation
        let proofNo = $("#addressproofno").val().trim();

        if (proofNo === "") {
            $("#addressproofno_error").text("Address Proof Number is required");
            addressValid = false;
        } else {
            $("#addressproofno_error").text("");
        }

        // 3️⃣ File Validation (Uploaded OR Present)
        let hasAddressFile =
            $("#address_proof .file-link:not(.d-none) a").length > 0;

        if (!hasAddressFile) {
            $("#gst_doc_error").text("Address Proof Document must be uploaded");
            addressValid = false;
        } else {
            $("#gst_doc_error").text("");
        }

        // ❌ IF INVALID
        if (!addressValid) {

            $(".nav-item").each(function () {
                if ($(this).text().trim() === "Staff & Bank Details") {
                    $(this).addClass("tab-error-bg");
                    $(this).trigger("click");
                }
            });

            document.getElementById("address_proof").scrollIntoView({
                behavior: "smooth",
                block: "center",
            });

            return false;
        }

        // Clear type error
        $(document).on("change", "#type_doc", function () {
            if ($(this).val()) {
                $("#type_error").text("");
            }
        });

        // Clear number error
        $(document).on("keyup", "#addressproofno", function () {
            if ($(this).val().trim() !== "") {
                $("#addressproofno_error").text("");
            }
        });

        // Declaration Checkboxes
        const declaration1Checked = $("#declarationCheckbox").is(":checked");
        const declaration2Checked = $("#declarationCheckbox1").is(":checked");

        if (!declaration1Checked) {
            $("#declaration3_error").text(
                "⚠ Please check this declaration before proceeding.",
            );
            isValid = false;
        }

        if (!declaration2Checked) {
            $("#declaration4_error").text(
                "⚠ Please check this declaration before proceeding.",
            );
            isValid = false;
        }

        // Clear errors on change
        $("#declarationCheckbox").on("change", function () {
            if ($(this).is(":checked")) {
                $("#declaration3_error").text("");
            }
        });

        $("#declarationCheckbox1").on("change", function () {
            if ($(this).is(":checked")) {
                $("#declaration4_error").text("");
            }
        });



        // let bankValidity = $("input[name='bank_validity']").val().trim();
        if (!checkBankValidity(bankValidity)) {

            $(".nav-item").each(function () {
                if ($(this).text().trim() === "Staff & Bank Details") {
                    $(this).addClass("tab-error-bg");
                    $(this).trigger("click");
                }
            });

            // Don't overwrite the Laravel error message here.

            const bankValidityInput = $("input[name='bank_validity']")[0];

            if (bankValidityInput) {
                bankValidityInput.scrollIntoView({
                    behavior: "smooth",
                    block: "center",
                });

                bankValidityInput.focus();
            }

            return false;
        }



        // --------------------equipment data--------------------
        let equipmentValid = true;

        $(".equipment-row").each(function () {
            let row = $(this);

            let serial = row.find('input[name="serial_no[]"]');
            let model = row.find('input[name="model[]"]');
            let date = row.find('input[name="date_of_test[]"]');

            let testFile = row.find('input[name^="instrument_test_report"]')[0];
            let purchaseFile = row.find(
                'input[name^="instrument_purchase_report"]',
            )[0];

            let presentTest = row.find(".present-test-file").length;
            let presentPurchase = row.find(".present-purchase-file").length;

            // SERIAL
            if (serial.val().trim() === "") {
                row.find(".serial_error").text("Serial Number required");
                equipmentValid = false;
            } else {
                row.find(".serial_error").text("");
            }


            // DATE
            if (date.val().trim() === "") {
                row.find(".date_error").text("Date of Test required");
                equipmentValid = false;
            } else {
                row.find(".date_error").text("");
            }

            // Check if link exists below input
            // TEST
            let testCell = row.find('input[name^="instrument_test_report"]').closest("td");
            let hasTestFile = testFile.files.length > 0 || testCell.find(".uploaded-file, .file-link").length > 0;

            // PURCHASE
            let purchaseCell = row.find('input[name^="instrument_purchase_report"]').closest("td");
            let hasPurchaseFile = purchaseFile.files.length > 0 || purchaseCell.find(".uploaded-file, .file-link").length > 0;

            if (!hasTestFile) {
                row.find(".instrument_test_report_error").text("Upload Test Report");
                equipmentValid = false;
            } else {
                row.find(".instrument_test_report_error").text("");
            }

            if (!hasPurchaseFile) {
                row.find(".instrument_purchase_report_error").text("Upload Purchase Report");
                equipmentValid = false;
            } else {
                row.find(".instrument_purchase_report_error").text("");
            }


        });

        // -----------------remove errors----------------
        $(document).on("keyup change", 'input[name="serial_no[]"]', function () {
            if ($(this).val().trim() !== "") {
                $(this).closest("tr").find(".serial_error").text("");
            }
        });

        $(document).on("change", 'input[name="date_of_test[]"]', function () {
            if ($(this).val().trim() !== "") {
                $(this).closest("tr").find(".date_error").text("");
            }
        });

        $(document).on(
            "change",
            'input[name^="instrument_test_report"]',
            function () {
                if (this.files.length > 0) {
                    $(this)
                        .closest("tr")
                        .find(".instrument_test_report_error")
                        .text("");
                }
            },
        );

        $(document).on(
            "change",
            'input[name^="instrument_purchase_report"]',
            function () {
                if (this.files.length > 0) {
                    $(this)
                        .closest("tr")
                        .find(".instrument_purchase_report_error")
                        .text("");
                }
            },
        );

        if (!equipmentValid) {
            Swal.fire({
                icon: "warning",
                width: 450,
                title: "Incomplete Equipment Details",
                text: "All equipment fields and documents are mandatory.",
                confirmButtonText: "OK",
            });

            // Auto open Equipment tab
            $(".nav-item").each(function () {
                if ($(this).text().trim() === "Equipment / Instruments List") {
                    $(this).addClass("tab-error-bg");
                    $(this).trigger("click");
                }
            });

            return false;
        }

        // -------------------------------------

        if (isValid) {
            submitFormAFinal_return(formData);
            // showDeclarationPopupformA(formData);
        }
    });

    function validateBStaffCertificate(
        staffCategory,
        certificateNo,
        firstIssue,
        validityFrom,
        validityTo,
        license_number,
        appl_type
    ) {

        return $.ajax({

            url: BASE_URL + "/check-cc-certificate",

            type: "POST",

            dataType: "json",

            data: {

                _token: $('meta[name="csrf-token"]').attr("content"),

                staffcategory: staffCategory,

                certificate_no: certificateNo,

                dateof_issue: firstIssue,

                valid_from: validityFrom,

                valid_to: validityTo,
                license_number: license_number,

                appl_type: appl_type
            },

            success: function (response) {

            },

            error: function (xhr) {

            }

        });
    }

    function checkvaliditydatesformA_return(formData, actionType = "") {
        let firstCertNo = $("input[name='cc_number[]']").eq(0).val()?.trim();
        let firstCertValidity = $("input[name='cc_validity[]']")
            .eq(0)
            .val()
            ?.trim();
        let bankValidity = $("input[name='bank_validity']").val()?.trim();
        let appl_type = $("input[name='appl_type']").val()?.trim();
        let form_name = $("input[name='form_name']").val()?.trim();

        // If missing data → skip DB check
        if (!firstCertNo || !firstCertValidity || !bankValidity) {
            formData.append("check_value", "NO");
            showDeclarationPopupformA(formData);
            return;
        }

        $.ajax({
            url: BASE_URL + "/check_ealicence_validity",
            type: "POST",
            headers: {
                "X-CSRF-TOKEN": $('meta[name="csrf-token"]').attr("content"),
            },
            data: {
                firstCertNo: firstCertNo,
                qc_validity_date: firstCertValidity,
                bank_validity: bankValidity,
                appl_type: appl_type,
                form_name: form_name,
            },
            success: function (res) {
                // ⚠️ INVALID FROM DB
                if (res.status === "INVALID") {
                    let msgHtml = `
                     <hr>
                    <div style="text-align:left;font-size:15px;">
                        <p>QC Certificate No:<b> ${firstCertNo} </b> Validity:<b> ${formatDDMMYYYY(firstCertValidity)} </b></p>

                        <p>Bank Solvency Validity:<b> ${formatDDMMYYYY(bankValidity)} </b></p>
                        <hr>
                        <h6 style="font-weight:bold;line-height:30px;text-align:center;color:red;">
                            ${res.message} (${formatDDMMYYYY(res.licence_validitydate)})<br>
                           Hence, Licence will be issued up to the expiry date (${formatDDMMYYYY(res.renewal_period)}) <br>
                            Confirm to proceed?
                        </h6>
                    </div>
                `;

                    Swal.fire({
                        title: "Important Notice",
                        width: 750,
                        html: msgHtml,
                        showCancelButton: true,
                        confirmButtonText: "OK",
                        cancelButtonText: "Cancel",
                        confirmButtonColor: "#0d6efd", // Bootstrap primary blue
                        cancelButtonColor: "red",
                        allowOutsideClick: false,
                    }).then((result) => {
                        if (result.isConfirmed) {
                            formData.append("check_value", "YES");
                            submitFormAFinal_return(formData);
                        } else {
                            formData.append("check_value", "NO");
                            actionType = "draft";
                            submitFormAFinal_return(formData, actionType);
                        }
                    });
                } else {
                    // ✅ VALID
                    formData.append("check_value", "NO");
                    submitFormAFinal_return(formData);
                }
            },
            error: function () {
                Swal.fire("Error", "Validity check failed", "error");
            },
        });
    }

    function storeValidityCheck(checkValue) {
        $.ajax({
            url: "/storevaliditycheck_cl",
            type: "POST",
            data: {
                check_value: checkValue,
                application_id: $("input[name='application_id']").val(),
                form_name: "FORM_A",
                license_name: "CL",
                _token: $('meta[name="csrf-token"]').attr("content"),
            },
        });
    }

    function formatDDMMYYYY(dateStr) {
        if (!dateStr) return "";
        const d = new Date(dateStr);
        const day = String(d.getDate()).padStart(2, "0");
        const month = String(d.getMonth() + 1).padStart(2, "0");
        const year = d.getFullYear();
        return `${day}-${month}-${year}`;
    }

    function submitFormAFinal_return(formData, actionType) {

        if (!formData.has("check_value")) {
            formData.append("check_value", "NO");
        }

        formData.append("form_action", actionType);


        let applType = $("#appl_type").val()?.trim();
        let postUrl = BASE_URL + "/forma/storereturn";


        $.ajax({
            url: postUrl,
            type: "POST",
            data: formData,
            contentType: false,
            processData: false,
            headers: {
                "X-CSRF-TOKEN": $('meta[name="csrf-token"]').attr("content"),
            },
            beforeSend: function () {
                $(".save-draft, .submit-payment").prop("disabled", true);
            },
            success: function (response) {
                const loginId = response.login_id;
                const actionType = response.actionType;

                historystoreAreturn(loginId);

                if (response.smsMessage) {
                    showOtpToast(response.smsMessage);
                }

                if (actionType === "draft") {
                    Swal.fire({
                        width: 450,
                        title: "Draft Saved!",
                        html: `Your Application ID is <strong>${loginId}</strong>`,
                        icon: "success",
                    }).then(() => {
                        window.location.href = BASE_URL + "/dashboard";
                    });
                } else {
                    Swal.fire({
                        icon: "success",
                        width: 500,
                        title: "Application Submitted",
                        // text: "Application Submitted.",
                        confirmButtonText: "OK",
                    }).then((result) => {
                        if (result.isConfirmed) {
                            window.location.href = BASE_URL + "/dashboard";
                        }
                    });
                }
            },

            error: function (xhr) {
                $(".save-draft, .submit-payment").prop("disabled", false);
                if (xhr.status === 422) {
                    let errors = xhr.responseJSON.errors;
                    $.each(errors, function (field, message) {
                        $(`#${field}_error`).text(message);
                    });
                } else {
                    Swal.fire(
                        "Error!",
                        "Fields 1 and 2 are Missing Fill it Properly.",
                        "error",
                    );
                }
            },
        });
    }

    function historystoreAreturn(loginId) {

            // alert(loginId);

            $.ajax({
                url: BASE_URL + "/historystoreA",
                type: "POST",
                data: {
                    applicationId: loginId,
                    _token: $('meta[name="csrf-token"]').attr('content')
                },
                success: function (response) {

                    console.log("History stored successfully", response);

                },
                error: function (xhr) {

                    console.error("History storage failed", xhr.responseText);

                }
            });

        }

    function showOtpToast(message) {

        const toast = document.createElement("div");

        toast.textContent = message;

        toast.style.cssText = `
                position: fixed;
                top: 20px;
                right: 20px;
                z-index: 999999;
                background: #198754;
                color: white;
                padding: 16px 25px;
                border-radius: 8px;
                box-shadow: 0 4px 15px rgba(0,0,0,0.2);
                max-width: 350px;
                font-size: 14px;
                line-height: 1.6;
            `;

        document.body.appendChild(toast);

        setTimeout(function () {
            toast.remove();
        }, 30000);
    }

    // -------------------------------------------------------------------------------------formA end--------------

    // ---------------verify formA license---------------
    function verifyCompetencyCertificate(e, btn) {
        e.preventDefault();

        const $parent = $(btn).closest(".row");
        let licenseNumber = $parent.find(".competency_number").val().trim();
        const date = $parent.find(".competency_validity").val().trim();
        const resultBox = $parent.find(".competency_verify_result");
        const statusInput = $parent.find(".proprietor_cc_verify"); // fixed selector

        const prefixPattern = /^(WH|C|B|L)/i;

        if (!licenseNumber || !date) {
            resultBox.text("⚠️ Enter license number and date.");
            statusInput.val("0");
            return;
        }

        // hide the blade Valid/Invalid block
        $parent.find(".license-status").hide();

        if (!prefixPattern.test(licenseNumber)) {
            resultBox.html(
                `<span class="text-danger">⚠️ License number must start with WH, C, or B, L.</span>`,
            );
            statusInput.val("0");
            return;
        }

        // Remove prefix (if needed by backend)
        licenseNumber = licenseNumber.replace(/^(WH|C|B)/i, "");

        resultBox.html(`<span class="text-info">Verifying...</span>`);

        $.ajax({
            url: BASE_URL + "/verifylicenseformAccc",
            method: "POST",
            data: {
                license_number: licenseNumber,
                date: date,
                _token: $('meta[name="csrf-token"]').attr("content"),
            },
            success: function (response) {
                if (response.exists) {
                    resultBox.html(
                        `<span class="text-success">&#10004; Valid License.</span>`,
                    );
                    statusInput.val("1"); // append 1 for valid
                } else {
                    resultBox.html(
                        `<span class="text-danger">&#10060; Invalid License.</span>`,
                    );
                    statusInput.val("0"); // append 0 for invalid
                }
            },
            error: function (xhr) {
                resultBox.html(
                    `<span class="text-danger">🚫 Error verifying license. Try again.</span>`,
                );
                statusInput.val("0");
                console.error(xhr.responseText);
            },
        });
    }

    // function verifyCompetencyCertificate(e, btn) {
    //     e.preventDefault();

    //     const $parent = $(btn).closest('.row');
    //     let licenseNumber = $parent.find('.competency_number').val().trim();
    //     const date = $parent.find('.competency_validity').val().trim();
    //     const resultBox = $parent.find('.competency_verify_result');
    //     const statusInput = $parent.find('.competency_status'); // hidden input

    //     const prefixPattern = /^(WH|C|B)/i;

    //     if (!licenseNumber || !date) {
    //         resultBox.text('⚠️ Enter license number and date.');
    //         statusInput.val("0");
    //         return;
    //     }

    //     $(btn).closest('.row').find('.license-status').hide();

    //     if (!prefixPattern.test(licenseNumber)) {
    //         resultBox.html(`<span class="text-danger">⚠️ License number must start with WH, C, or B.</span>`);
    //         statusInput.val("0");
    //         return;
    //     }

    //     // Remove prefix (optional based on your backend logic)
    //     licenseNumber = licenseNumber.replace(/^(WH|C|B)/i, '');

    //     resultBox.html(`<span class="text-info">Verifying...</span>`);

    //     $.ajax({
    //         url: "/verifylicenseformAccc",
    //         method: 'POST',
    //         data: {
    //             license_number: licenseNumber,
    //             date: date,
    //             _token: $('meta[name="csrf-token"]').attr('content')
    //         },
    //         success: function(response) {
    //             if (response.exists) {
    //                 resultBox.html(`<span class="text-success">&#10004; Valid verified.</span>`);
    //                 statusInput.val("1");
    //             } else {
    //                 resultBox.html(`<span class="text-danger">&#10060; Invalid found.</span>`);
    //                 statusInput.val("0");
    //             }
    //         },
    //         error: function(xhr) {
    //             resultBox.html(`<span class="text-danger">🚫 Error verifying license. Try again.</span>`);
    //             statusInput.val("0");
    //             console.error(xhr.responseText);
    //         }
    //     });
    // }

    function verifyCompetencyCertificateincrease(e, btn) {
        e.preventDefault();

        const $parent = $(btn).closest(`[class^="competency-fields-"]`);
        let licenseNumber = $parent.find(".competency_number").val().trim();
        const date = $parent.find(".competency_validity").val().trim();
        const resultBox = $parent.find(".competency_verify_result");
        const statusInput = $parent.find(".competency_status"); //  Hidden input box to store status (1/0)

        const prefixPattern = /^(WH|C|B)/i;

        if (!licenseNumber || !date) {
            resultBox.text("⚠️ Enter license number and date.");
            statusInput.val("0"); //  Not verified
            return;
        }

        if (!prefixPattern.test(licenseNumber)) {
            resultBox.html(
                `<span class="text-danger">⚠️ License number must start with WH, C, or B.</span>`,
            );
            statusInput.val("0"); //  Not verified
            return;
        }

        // Strip prefix
        licenseNumber = licenseNumber.replace(/^(WH|C|B)/i, "");

        resultBox.html(`<span class="text-info">Verifying...</span>`);

        $.ajax({
            url: BASE_URL + "/verifylicenseformAccc",
            method: "POST",
            data: {
                license_number: licenseNumber,
                date: date,
                _token: $('meta[name="csrf-token"]').attr("content"),
            },
            success: function (response) {
                if (response.exists) {
                    resultBox.html(
                        `<span class="text-success">&#10004; Valid License.</span>`,
                    );
                    statusInput.val("1");
                } else {
                    resultBox.html(
                        `<span class="text-danger">&#10060; Invalid License.</span>`,
                    );
                    statusInput.val("0");
                }
            },
            error: function (xhr) {
                resultBox.html(
                    `<span class="text-danger">🚫 Error verifying license. Try again.</span>`,
                );
                statusInput.val("0");
                console.error(xhr.responseText);
            },
        });
    }

    // ----------------------------------------
    function verifyeaCertificateincrease(e, btn) {
        e.preventDefault();

        const $parent = $(btn).closest(".row");
        const licenseNumberInput = $parent.find(".ea_license_number_index");
        const dateInput = $parent.find(".ea_license_validity_index");
        const resultBox = $parent.find(".verifyeaincrease_result");
        const statusInput = $parent.find(".contactor_license_verify"); //  Actual input field for status

        let licenseNumber = licenseNumberInput.val().trim();
        const date = dateInput.val().trim();

        const prefixPattern = /^(EA|L)/i;

        if (!licenseNumber || !date) {
            resultBox.text("⚠️ Enter license number and date.");
            statusInput.val("0");
            return;
        }

        if (!prefixPattern.test(licenseNumber)) {
            resultBox.html(
                `<span class="text-danger">⚠️ License number must start with EA or L.</span>`,
            );
            statusInput.val("0");
            return;
        }

        licenseNumber = licenseNumber.replace(/^EA/i, "");
        resultBox.html(`<span class="text-info">Verifying...</span>`);

        $.ajax({
            url: BASE_URL + "/verifylicenseformAea_appl",
            method: "POST",
            data: {
                license_number: licenseNumber,
                date: date,
                _token: $('meta[name="csrf-token"]').attr("content"),
            },
            success: function (response) {
                if (response.exists) {
                    resultBox.html(
                        `<span class="text-success">&#10004; Valid License.</span>`,
                    );
                    statusInput.val("1");
                } else {
                    resultBox.html(
                        `<span class="text-danger">&#10060; Invalid License.</span>`,
                    );
                    statusInput.val("0");
                }
            },
            error: function (xhr) {
                resultBox.html(
                    `<span class="text-danger">🚫 Error verifying license. Try again.</span>`,
                );
                statusInput.val("0");
                console.error(xhr.responseText);
            },
        });
    }

    function verifyeaCertificate(e, btn) {
        e.preventDefault();
        // alert('111');
        const $parent = $(btn).closest(".row");
        let licenseNumber = $parent.find(".ea_license_number").val().trim();
        const date = $parent.find(".ea_validity").val().trim();
        const resultBox = $parent.find(".competency_verifyea_result");
        const statusInput = $parent.find(".proprietor_contractor_verify"); // fixed to match hidden input

        const prefixPattern = /^(EA|L|ESA|ESB|EB)/i;

        // ✅ Hide the license-status block immediately on verify click
        $parent.find(".license-status").hide();

        if (!licenseNumber || !date) {
            resultBox.text("⚠️ Enter license number and date.");
            statusInput.val("0");
            return;
        }

        if (!prefixPattern.test(licenseNumber)) {
            resultBox.html(
                `<span class="text-danger">⚠️ License number must start with EA or ESA or ESB or EB Or LA.</span>`,
            );
            statusInput.val("0");
            return;
        }

        // Remove prefix for backend if required
        licenseNumber = licenseNumber.replace(/^EA/i, "");
        resultBox.html(`<span class="text-info">Verifying...</span>`);

        $.ajax({
            url: BASE_URL + "/verifylicenseformAea_appl",
            method: "POST",
            data: {
                license_number: licenseNumber,
                date: date,
                _token: $('meta[name="csrf-token"]').attr("content"),
            },
            success: function (response) {
                if (response.exists) {
                    resultBox.html(
                        `<span class="text-success">&#10004; Valid License.</span>`,
                    );
                    statusInput.val("1"); // ✅ Mark as verified
                } else {
                    resultBox.html(
                        `<span class="text-danger">&#10060; Invalid License.</span>`,
                    );
                    statusInput.val("0");
                }
            },
            error: function (xhr) {
                resultBox.html(
                    `<span class="text-danger">🚫 Error verifying license. Try again Check Date Properly.</span>`,
                );
                statusInput.val("0");
                console.error(xhr.responseText);
            },
        });
    }

    // function verifyeaCertificate(e, btn) {
    //     e.preventDefault();

    //     const $parent = $(btn).closest('.row');
    //     let licenseNumber = $parent.find('.ea_license_number').val().trim();
    //     const date = $parent.find('.ea_validity').val().trim();
    //     const resultBox = $parent.find('.competency_verifyea_result');
    //     const statusInput = $parent.find('.contactor_license_verify'); // Hidden input

    //     const prefixPattern = /^EA/i;

    //     if (!licenseNumber || !date) {
    //         resultBox.text('⚠️ Enter license number and date.');
    //         statusInput.val("0");
    //         return;
    //     }

    //     if (!prefixPattern.test(licenseNumber)) {
    //         resultBox.html(`<span class="text-danger">⚠️ License number must start with EA.</span>`);
    //         statusInput.val("0");
    //         return;
    //     }

    //     licenseNumber = licenseNumber.replace(/^EA/i, '');
    //     resultBox.html(`<span class="text-info">Verifying...</span>`);

    //     $.ajax({
    //         url: "/verifylicenseformAea_appl",
    //         method: 'POST',
    //         data: {
    //             license_number: licenseNumber,
    //             date: date,
    //             _token: $('meta[name="csrf-token"]').attr('content')
    //         },
    //         success: function(response) {
    //             if (response.exists) {
    //                 resultBox.html(`<span class="text-success">&#10004; Valid License .</span>`);
    //                 statusInput.val("1"); // ✅ Change the value in the input box
    //             } else {
    //                 resultBox.html(`<span class="text-danger">&#10060; Invalid License .</span>`);
    //                 statusInput.val("0");
    //             }
    //         },
    //         error: function(xhr) {
    //             resultBox.html(`<span class="text-danger">🚫 Error verifying license. Try again.</span>`);
    //             statusInput.val("0");
    //             console.error(xhr.responseText);
    //         }
    //     });
    // }

    // ----recent added---------------------
    function verifyeaCertificateprevoius(e, btn) {
        e.preventDefault();

        const $parent = $(btn).closest(".previous-license-fields");
        let licenseNumber = $parent
            .find(".previous_application_number")
            .val()
            .trim();
        const date = $parent.find(".previous_application_validity").val().trim();
        const resultBox = $parent.find("#verifyea_result");
        const hiddenInput = $parent.find(".previous_contractor_license_verify");

        $parent.find(".license-status").hide();
        const prefixPattern = /^(EA|LEA)/i;

        if (!licenseNumber || !date) {
            resultBox.text("⚠️ Enter license number and date.");
            hiddenInput.val(""); // keep null on missing input
            return;
        }

        if (!prefixPattern.test(licenseNumber)) {
            resultBox.html(
                `<span class="text-danger">⚠️ License number must start with EA or LEA.</span>`,
            );
            hiddenInput.val("0"); // invalid
            return;
        }

        // Normalize EA prefix
        licenseNumber = licenseNumber.replace(/^EA/i, "");
        resultBox.html(`<span class="text-info">Verifying...</span>`);

        $.ajax({
            url: BASE_URL + "/verifylicenseformAea_appl",
            method: "POST",
            data: {
                license_number: licenseNumber,
                date: date,
                _token: $('meta[name="csrf-token"]').attr("content"),
            },
            success: function (response) {
                if (response.exists) {
                    resultBox.html(
                        `<span class="text-success"><i class="fa fa-check"></i> Valid License</span>`,
                    );
                    hiddenInput.val("1"); // ✅ valid
                } else {
                    resultBox.html(
                        `<span class="text-danger">&#10060; Invalid License.</span>`,
                    );
                    hiddenInput.val("0"); // ❌ invalid
                }
            },
            error: function (xhr) {
                resultBox.html(
                    `<span class="text-danger">🚫 Error verifying license. Try again.</span>`,
                );
                hiddenInput.val("0"); // mark invalid on error
                console.error(xhr.responseText);
            },
        });
    }


    // -----------------QC staff check--------------
    function validateqcstaffcertificate(e, btn) {

        e.preventDefault();

        let $btn = $(btn);
        let $row = $btn.closest("tr");

        let licenseNumber = $.trim($row.find(".cc_qc_number").val()).toUpperCase();
        let validityDate = $.trim($row.find(".cc_qc_validity").val());

        let resultBox = $row.find(".competency_verify_result");
        let hiddenInput = $row.find(".staff_qccc_verify");

        if (!licenseNumber || !validityDate) {
            resultBox.html(
                '<span class="text-danger">Please enter Certificate Number and Validity Date.</span>'
            );
            hiddenInput.val("0");
            return;
        }

        // Allow only C or LC certificate numbers
        const regex = /^(C|LC)/i;

        if (!regex.test(licenseNumber)) {
            resultBox.html(
                '<span class="text-danger">Only C or LC Certificate Numbers are allowed.</span>'
            );
            hiddenInput.val("0");
            return;
        }

        // Remove prefix before sending to API
        let strippedNumber = licenseNumber.replace(/^(LC|C)/i, '');

        resultBox.html(
            '<span class="text-info">Verifying...</span>'
        );

        $.ajax({
            url: BASE_URL + "/verifylicenseformAqc",
            type: "POST",
            data: {
                license_number: strippedNumber,
                date: validityDate,
                _token: $('meta[name="csrf-token"]').attr("content")
            },

            success: function (response) {

                if (response.exists) {

                    resultBox.html(
                        '<span class="text-success"><i class="fa fa-check"></i> Valid Certificate</span>'
                    );

                    hiddenInput.val("1");



                } else {

                    resultBox.html(
                        '<span class="text-danger">Invalid Certificate.</span>'
                    );

                    hiddenInput.val("0");
                }
            },

            error: function (xhr) {

                resultBox.html(
                    '<span class="text-danger">Error verifying certificate.</span>'
                );

                hiddenInput.val("0");

                console.log(xhr.responseText);
            }
        });
    }

    // -----------------staff recent certificate check------------------------
    function validatestaffcertificateEA(e, btn) {


        e.preventDefault();

        const $row = $(btn).closest("tr");
        // ✅ Hide backend-rendered status immediately
        $row.find(".license-status").hide();

        const $tableBody = $row.closest("tbody");
        const index = $tableBody.find("tr").index($row);

        let licenseNumber = $row.find(".cc_number").val().trim();
        const date = $row.find(".cc_validity").val().trim();
        const resultBox = $row.find(".competency_verify_result");
        const hiddenInput = $row.find(".staff_cc_verify");

        if (!licenseNumber || !date) {
            resultBox.html(
                `<span class="text-danger">⚠️ Enter license number and validity date.</span>`,
            );
            hiddenInput.val("0");
            return;
        }

        //  First row rule
        if (index === 0 || index === 1) {
            const startsWithB = /^(B|LB)/i.test(licenseNumber);

            if (!startsWithB) {
                resultBox.html(
                    `<span class="text-danger">⚠️ License must start with 'B' or 'LB'.</span>`
                );
                hiddenInput.val("0");
                return;
            }
        } else {
            const prefixPattern = /^(H|C|B|LH|LB|LC)/i;

            if (!prefixPattern.test(licenseNumber)) {
                resultBox.html(
                    `<span class="text-danger">⚠️ License must start with H, C, B, LH, LB or LC.</span>`
                );
                hiddenInput.val("0");
                return;
            }
        }

        const strippedNumber = licenseNumber.replace(/^(WH|C|B|L|H)/i, "");
        resultBox.html(`<span class="text-info">Verifying...</span>`);

        const ajaxUrl =
            [0, 1].includes(index)
                ? "/verifylicensecc_blicense"
                : "/verifylicenseformAccc";

        $.ajax({
            url: BASE_URL + ajaxUrl,
            method: "POST",
            data: {
                license_number: strippedNumber,
                date: date,
                _token: $('meta[name="csrf-token"]').attr("content"),
            },
            success: function (response) {
                if (response.exists) {
                    resultBox.html(
                        `<span class="text-success small"><i class="fa fa-check"></i> Valid License</span>`,
                    );
                    hiddenInput.val("1"); // ✅ valid
                } else {
                    resultBox.html(
                        `<span class="text-danger"> Invalid License.</span>`,
                    );
                    hiddenInput.val("0"); // ❌ invalid
                }
            },
            error: function (xhr) {
                resultBox.html(
                    `<span class="text-danger">🚫 Error verifying license. Try again.</span>`,
                );
                hiddenInput.val("0");
                console.error(xhr.responseText);
            },
        });
    }

    function fillProprietorForm(data) {
        const $section = $("#proprietor-sectionfresh");
        $section.find(".error").remove();

        function showError($field, msg) {
            $field
                .closest(".col-md-6, .col-md-5, .col-md-4, .col-md-12")
                .append(`<span class="error text-danger">${msg}</span>`);
        }

        // Fill basics
        $section.find("input[name='proprietor_name[]']").val(data.name);
        $section.find("input[name='fathers_name[]']").val(data.father);
        $section.find("input[name='age[]']").val(data.age);
        $section.find("textarea[name='proprietor_address[]']").val(data.addr);
        $section.find("input[name='qualification[]']").val(data.qual);
        $section.find("input[name='present_business[]']").val(data.bus);

        // Errors
        if (!data.father)
            showError(
                $section.find("input[name='fathers_name[]']"),
                "Father/Husband name required",
            );
        if (!data.age)
            showError($section.find("input[name='age[]']"), "Age required");
        if (!data.addr)
            showError(
                $section.find("textarea[name='proprietor_address[]']"),
                "Address required",
            );
        if (!data.qual)
            showError(
                $section.find("input[name='qualification[]']"),
                "Qualification required",
            );
        if (!data.bus)
            showError(
                $section.find("input[name='present_business[]']"),
                "Present business required",
            );

        /* ---------------- COMPETENCY ---------------- */
        $section
            .find(
                `input[name^='competency_certificate_holding'][value="${data.competency}"]`,
            )
            .prop("checked", true);
        if (data.competency === "yes") {
            toggleCompetencyFields("proprietor", true);
            $section
                .find("input[name='competency_certificate_number[]']")
                .val(data.certno);
            $section
                .find("input[name='competency_certificate_validity[]']")
                .val(data.validity);

            if (!data.certno)
                showError(
                    $section.find("input[name='competency_certificate_number[]']"),
                    "Certificate number required",
                );
            if (!data.validity)
                showError(
                    $section.find(
                        "input[name='competency_certificate_validity[]']",
                    ),
                    "Validity date required",
                );
        }

        /* ---------------- EMPLOYMENT ---------------- */
        $section
            .find(`input[name^='presently_employed'][value="${data.employed}"]`)
            .prop("checked", true);
        if (data.employed === "yes") {
            toggleEmploymentFields("proprietor", true);
            $section
                .find("input[name='presently_employed_name[]']")
                .val(data.empname);
            $section
                .find("textarea[name='presently_employed_address[]']")
                .val(data.empaddr);

            if (!data.empname)
                showError(
                    $section.find("input[name='presently_employed_name[]']"),
                    "Employer name required",
                );
            if (!data.empaddr)
                showError(
                    $section.find("textarea[name='presently_employed_address[]']"),
                    "Employer address required",
                );
        }

        /* ---------------- EXPERIENCE ---------------- */
        $section
            .find(`input[name^='previous_experience'][value="${data.experience}"]`)
            .prop("checked", true);
        if (data.experience === "yes") {
            toggleExperienceFields("proprietor", true);
            $section
                .find("input[name='previous_experience_name[]']")
                .val(data.expname);
            $section
                .find("textarea[name='previous_experience_address[]']")
                .val(data.expaddr);
            $section
                .find("input[name='previous_experience_lnumber[]']")
                .val(data.explic);
            $section
                .find("input[name='previous_experience_lnumber_validity[]']")
                .val(data.expval);

            if (!data.expname)
                showError(
                    $section.find("input[name='previous_experience_name[]']"),
                    "Contractor name required",
                );
            if (!data.expaddr)
                showError(
                    $section.find("textarea[name='previous_experience_address[]']"),
                    "Contractor address required",
                );
            if (!data.explic)
                showError(
                    $section.find("input[name='previous_experience_lnumber[]']"),
                    "Licence number required",
                );
            if (!data.expval)
                showError(
                    $section.find(
                        "input[name='previous_experience_lnumber_validity[]']",
                    ),
                    "Validity date required",
                );
        }

        // Scroll
        $section[0].scrollIntoView({ behavior: "smooth", block: "start" });
    }

    // ---------------exp retrival----------------

    // flatpickr('input[name="competency_certificate_validity_to[]"]', {
    //     dateFormat: "d-m-Y",

    //     // onChange: function (selectedDates, dateStr, instance) {

    //     //     console.log("Selected Date:", dateStr);

    //     //     checkCompetencyCertificate();
    //     // }
    // });

    // flatpickr(
    //     // 'input[name="previous_validity_first_issue"],' +
    //     // 'input[name="previous_validity_from"],' +
    //     // 'input[name="previous_validity_to"],' +
    //     'input[name="staff_cc_first_issue[]"],' +
    //     'input[name="staff_cc_validity_from[]"],' +
    //     'input[name="staff_cc_validity_to[]"],' +
    //     'input[name="cc_validity[]"],' +

    //     'input[name="cc_firstissue[]"],' +
    //     'input[name="cc_validity_from[]"],' +
    //     'input[name="cc_validity_to[]"]',

    //     'input[name="cc_number[]"]',
    //     'input[name="cc_firstissue[]"]',

    //     {
    //         dateFormat: "d-m-Y",
    //         allowInput: true
    //     }
    // );


    //     flatpickr(
    //     'input[name^="staff_cc_first_issue"],' +
    //     'input[name^="staff_cc_validity_from"],' +
    //     'input[name^="staff_cc_validity_to"],' +
    //     'input[name^="cc_validity"],' +
    //     'input[name^="cc_firstissue"],' +
    //     'input[name^="cc_validity_from"],' +

    //     'input[name^="cc_validity_to"],' +
    //     'input[name^="date_of_test"],' +
    //     'input[name^="bank_validity"]',

    //     {
    //         dateFormat: "d-m-Y",
    //         allowInput: true
    //     }
    // );


    //     $('input[name="staff_cc_first_issue[]"], input[name="staff_cc_validity_from[]"], input[name="staff_cc_validity_to[]"]').each(function () {

    //    $(this).attr('autocomplete', 'off');
    //     $(this).prop('readonly', true);

    //         if (this._flatpickr) {
    //             this._flatpickr.set('allowInput', true);
    //             this._flatpickr.set('dateFormat', 'd-m-Y');
    //         }

    //         $(this).prop('readonly', false);
    //     });


    // flatpickr('input[name="competency_certificate_first_issue[]"]', {
    //     dateFormat: "d-m-Y"
    // });

    // flatpickr('input[name="competency_certificate_validity_from[]"]', {
    //     dateFormat: "d-m-Y"
    // });

    // flatpickr('input[name="dob[]"]', {
    //     dateFormat: "d-m-Y"
    // });

    // flatpickr('input[name="competency_certificate_validity_to[]"]', {
    //     dateFormat: "d-m-Y",

    //     onChange: function (selectedDates, dateStr) {

    //         let certificateNo =
    //             $('input[name="competency_certificate_number[]"]').first().val();

    //         let firstIssue =
    //             $('input[name="competency_certificate_first_issue[]"]').first().val();

    //         let validFrom =
    //             $('input[name="competency_certificate_validity_from[]"]').first().val();

    //         let validTo = dateStr;

    //         // if (certificateNo && firstIssue && validFrom && validTo) {
    //         //     checkCompetencyCertificate();
    //         // }
    //     }
    // });
    // qcstaff-----------
    // ============================================================
    // ADD QC / QSC STAFF BUTTON
    // ============================================================
    $(document).on("click", "#add_qc_staff", function () {

        let $section = $("#staffqc_datasection");


        let qcStaffCount = $("#staffqc-records tr.staffqc-record").length;

        // Maximum 5 QC staff allowed
        if (qcStaffCount >= 5) {
            Swal.fire({
                icon: 'warning',
                title: 'Maximum Limit Reached',
                text: 'Maximum 5 QC staffs are allowed.',
                confirmButtonText: 'OK'
            });

            return false;
        }


        // Get the next index from the current table rows
        let staffRowIndex = getNextQCStaffIndex();

        // Store the current index in the form section
        $section.attr("data-current-row-index", staffRowIndex);

        // Assign the index to the upload buttons
        $section.find(".upload-btn")
            .attr("data-row-index", staffRowIndex);

        // Continue with your existing reset code
        $section.find(".staffqc_category").val("");

        $section.find(
            'input[name="staff_cc_no[]"],' +
            'input[name="staff_cc_first_issue[]"],' +
            'input[name="staff_cc_validity_from[]"],' +
            'input[name="staff_cc_validity_to[]"]'
        ).val("");

        $section.find(".app-doc-file, .cons-doc-file").val("");
        $section.find(".file-link").empty();

        $("#certificate-holder-name").text("");
        $("#qc_upload_section").hide();

        $section.find(".text-danger").text("");

        $section.slideDown();

        $("html, body").animate({
            scrollTop: $section.offset().top - 100
        }, 500);
    });

    // ============================================================
    // SAVE QC / QSC STAFF
    // ============================================================


    $(document).on("click", "#verify_qc_staff", function () {

        let $section = $("#staffqc_datasection");

        let license_number =
            $("input[name='license_number']").val()?.trim() || "";

        let appl_type =
            $("input[name='appl_type']").val()?.trim() || "";

        // alert(license_number);

        // =====================================================
        // 1. DETECT ADD / EDIT MODE
        // =====================================================

        let isEditMode = $.trim($("#edit_qc_id").val() || "") !== "";

        // Always read the current editable certificate number.
        // This works for both Add and Edit.
        let certificateNo = $.trim(
            $section.find('input[name="staff_cc_no[]"]').last().val() || ""
        );

        let firstIssue = $.trim(
            $section.find('input[name="staff_cc_first_issue[]"]').last().val() || ""
        );

        let validityFrom = $.trim(
            $section.find('input[name="staff_cc_validity_from[]"]').last().val() || ""
        );

        let validityTo = $.trim(
            $section.find('input[name="staff_cc_validity_to[]"]').last().val() || ""
        );

        // =====================================================
        // 2. CLEAR PREVIOUS RESULT
        // =====================================================

        $("#certificate-holder-name").text("");


        $(".staff-verify-error").text("");

        $section.attr("data-qc-verified", "0");

        $("#qc_upload_section").hide();

        $("#save_qc").prop("disabled", true);
        $("#update_qc").prop("disabled", true);

        // =====================================================
        // 3. VALIDATION
        // =====================================================

        let hasError = false;

        if (!certificateNo) {
            $section.find(".staff-cc-error")
                .text("Please enter Certificate Number.");
            hasError = true;
        }

        if (!firstIssue) {
            $section.find(".staff-first-issue-error")
                .text("Please enter Certificate First Issue.");
            hasError = true;
        }

        if (!validityFrom) {
            $section.find(".staff-validity-from-error")
                .text("Please enter Validity From Date.");
            hasError = true;
        }

        if (!validityTo) {
            $section.find(".staff-validity-to-error")
                .text("Please enter Validity To Date.");
            hasError = true;
        }

        if (hasError) {
            return;
        }

        // =====================================================
        // 4. VERIFY CERTIFICATE
        // =====================================================

        let $button = $(this);

        $.ajax({

            url: BASE_URL + "/check-qc-certificate",
            type: "POST",

            data: {
                _token: $('meta[name="csrf-token"]').attr("content"),
                staffcategory: "QC",
                certificate_no: certificateNo,
                dateof_issue: firstIssue,
                valid_from: validityFrom,
                valid_to: validityTo,
                license_number: license_number,
                appl_type: appl_type

            },

            beforeSend: function () {

                $button.prop("disabled", true).text("Verifying...");

                $("#certificate-holder-name").text("Checking...");
            },

            success: function (response) {

                // =================================================
                // 5. VERIFICATION SUCCESS
                // =================================================

                if (response.status === true && response.data) {

                    let holderName = response.data.applicant_name || "";

                    $("#certificate-holder-name").text(holderName);

                    $section.attr("data-qc-verified", "1");


                    // Remove warning after successful verification.
                    $section.find(".staff-reverify-message").remove();

                    // Show upload section.
                    $("#qc_upload_section").slideDown();

                    // Store application ID.
                    if ($("#qc_application_id").length === 0) {

                        $("<input>", {
                            type: "hidden",
                            id: "qc_application_id",
                            name: "qc_application_id",
                            value: response.data.application_id || ""
                        }).appendTo($section);

                    } else {

                        $("#qc_application_id")
                            .val(response.data.application_id || "");
                    }

                    // Enable the correct button according to mode.
                    if (isEditMode) {

                        $("#update_qc").prop("disabled", false);

                    } else {

                        $("#save_qc").prop("disabled", false);
                    }

                } else {

                    // =================================================
                    // 6. VERIFICATION FAILED
                    // =================================================

                    $("#certificate-holder-name").text("");
                    $section.find(".staff-reverify-message").remove();
                    $section.attr("data-qc-verified", "0");

                    $("#qc_upload_section").hide();

                    $("#save_qc").prop("disabled", true);
                    $("#update_qc").prop("disabled", true);

                    $(".staff-verify-error").text(
                        response.message ||
                        "Certificate verification failed."
                    );
                }
            },

            error: function (xhr) {

                console.log('HTTP Status:', xhr.status);
                console.log('Response:', xhr.responseJSON || xhr.responseText);

                $("#certificate-holder-name").text("");

                $section.attr("data-qc-verified", "0");

                $("#qc_upload_section").hide();

                $("#save_qc").prop("disabled", true);
                $("#update_qc").prop("disabled", true);

                let message = "Unable to verify certificate. Please try again.";

                if (xhr.responseJSON && xhr.responseJSON.message) {
                    message = xhr.responseJSON.message;
                }

                $(".staff-verify-error").text(message);
            },

            complete: function () {

                $button.prop("disabled", false).text("Verify Staff");
            }

        });

    });


    $(document).on("click", "#save_qc", function (e) {

        e.preventDefault();

        let $section = $("#staffqc_datasection");

        // =========================================
        // APPLICATION DETAILS
        // =========================================

        let applicationId = $("#qc_application_name").val();

        let form_name = $("#form_name").val();
        let license_name = $("#license_name").val();
        let appl_type = $("#appl_type").val();

        // =========================================
        // QC STAFF DETAILS
        // =========================================

        let ccNo = $section.find("input[name='staff_cc_no[]']").val();

        let firstIssue = $section
            .find("input[name='staff_cc_first_issue[]']").val();

        let validityFrom = $section
            .find("input[name='staff_cc_validity_from[]']").val();

        let validityTo = $section
            .find("input[name='staff_cc_validity_to[]']").val();

        let certificateHolderName = $.trim(
            $("#certificate-holder-name").text()
        );

        // =========================================
        // DOCUMENT LINKS
        // =========================================

        let appDocLink = $section
            .find(".app-doc-file")
            .siblings(".file-link")
            .find("a")
            .prop("href") || "";

        let consDocLink = $section
            .find(".cons-doc-file")
            .siblings(".file-link")
            .find("a")
            .prop("href") || "";

        // =========================================
        // VALIDATION
        // =========================================


        if (!certificateHolderName) {

            Swal.fire({
                title: "Validation Error",
                text: "Certificate holder name is required.",
                icon: "warning",
                width: 450,
                confirmButtonText: "OK"
            });

            return;
        }

        if (!ccNo) {

            Swal.fire({
                title: "Validation Error",
                text: "CC Number is required.",
                icon: "warning",
                width: 450,
                confirmButtonText: "OK"
            });

            return;
        }

        if (!firstIssue || !validityFrom || !validityTo) {

            Swal.fire({
                title: "Validation Error",
                text: "Please check all CC dates.",
                icon: "warning",
                width: 450,
                confirmButtonText: "OK"
            });

            return;
        }

        if (!appDocLink || !consDocLink) {

            Swal.fire({
                title: "Document Required",
                text: "Please upload both Appointment and Consent documents.",
                icon: "warning",
                width: 450,
                confirmButtonText: "OK"
            });

            return;
        }

        // =========================================
        // AJAX SAVE
        // =========================================

        $.ajax({

            url: BASE_URL + "/save-qc-staff",

            type: "POST",

            data: {
                _token: $('meta[name="csrf-token"]').attr("content"),

                application_id: applicationId,

                staff_name: certificateHolderName,

                staff_cc_no: ccNo,

                first_issue: firstIssue,

                validity_from: validityFrom,

                validity_to: validityTo,

                app_doc: appDocLink,

                cons_doc: consDocLink,

                form_name: form_name,

                license_name: license_name,

                appl_type: appl_type
            },

            beforeSend: function () {

                $("#save_qc").prop("disabled", true);

            },

            success: function (response) {

                if (!response.status) {
                    alert(response.message || "Unable to save QC staff.");
                    return;
                }

                // =====================================
                // ADD / UPDATE TABLE ROW
                // =====================================

                addQCStaffRecord(

                    "QC",

                    certificateHolderName,

                    ccNo,

                    firstIssue,

                    validityFrom,

                    validityTo,

                    15000,

                    appl_type,

                    appDocLink,

                    "Appointment Letter",

                    consDocLink,

                    "Consent Letter",

                    false,                  // New staff: fee applicable

                    response.row_index,

                    response.staff_id

                );

                // =====================================
                // UPDATE SERIAL NUMBERS
                // =====================================

                updateQCStaffSerialNumbers();

                // =====================================
                // UPDATE TOTAL FEE
                // =====================================

                updateQCStaffTotalFee();

                Swal.fire({
                    title: "Success!",
                    text: response.message,
                    icon: "success",
                    width: 450,
                    confirmButtonText: "OK"
                });

                // =====================================
                // HIDE FORM
                // =====================================

                $section.slideUp();

                // =====================================
                // RESET FORM
                // =====================================

                resetQCStaffForm();

            },

            error: function (xhr) {

                console.error(xhr.responseText);

                let message = "Unable to save QC staff.";

                if (xhr.responseJSON && xhr.responseJSON.message) {
                    message = xhr.responseJSON.message;
                }

                alert(message);

            },

            complete: function () {

                $("#save_qc").prop("disabled", false);

            }

        });

    });

    // ============================================================
    // ADD QC / QSC STAFF ROW
    // ============================================================

    function addQCStaffRecord(
        category,
        certificateHolderName,
        ccNo,
        firstIssue,
        validityFrom,
        validityTo,
        fee,
        appl_type,
        appDocLink = "",
        appDocName = "",
        consDocLink = "",
        consDocName = "",
        isExisting = false,
        staffRowIndex = null,
        savedStaffId = ""
    ) {

        // ========================================================
        // 1. GET ROW INDEX
        // ========================================================

        if (
            staffRowIndex === null ||
            staffRowIndex === undefined ||
            staffRowIndex === ""
        ) {
            staffRowIndex = getNextQCStaffIndex();
        }

        let appDocIndex = staffRowIndex;
        let consDocIndex = staffRowIndex;


        // ========================================================
        // 2. ESCAPE HTML VALUES
        // ========================================================

        function escapeHtml(value) {
            return $("<div>")
                .text(value == null ? "" : String(value))
                .html();
        }

        let safeCategory = escapeHtml(category);
        let safeName = escapeHtml(certificateHolderName);
        let safeCCNo = escapeHtml(ccNo);

        let safeFirstIssue = escapeHtml(formatDateDisplay(firstIssue));
        let safeValidityFrom = escapeHtml(formatDateDisplay(validityFrom));
        let safeValidityTo = escapeHtml(formatDateDisplay(validityTo));

        let safeAppDocLink = escapeHtml(appDocLink);
        let safeConsDocLink = escapeHtml(consDocLink);

        let safeAppDocName = escapeHtml(
            appDocName || "Appointment Letter"
        );

        let safeConsDocName = escapeHtml(
            consDocName || "Consent Letter"
        );


        // ========================================================
        // 3. CREATE TABLE ROW
        // ========================================================

        let row = `
        <tr class="staffqc-record"
            data-id="${escapeHtml(savedStaffId)}"
            data-row-index="${escapeHtml(staffRowIndex)}"
            data-existing="${isExisting ? "1" : "0"}">

            <!-- S.NO -->
            <td class="sno"></td>

            <!-- STAFF DETAILS -->
            <td>

                <input type="hidden"
                    name="staffqc_id[]"
                    value="${escapeHtml(savedStaffId)}">

                <input type="hidden"
                    name="row_index[]"
                    value="${escapeHtml(staffRowIndex)}">

                <input type="hidden"
                    name="staffqc_category[]"
                    value="${safeCategory}">

                <input type="hidden"
                    name="staff_cc_no[]"
                    value="${safeCCNo}">

                <input type="hidden"
                    name="first_issue[]"
                    value="${safeFirstIssue}">

                <input type="hidden"
                    name="validity_from[]"
                    value="${safeValidityFrom}">

                <input type="hidden"
                    name="validity_to[]"
                    value="${safeValidityTo}">

                <input type="hidden"
                    name="app_doc[]"
                    value="${escapeHtml(appDocIndex)}">

                <input type="hidden"
                    name="cons_doc[]"
                    value="${escapeHtml(consDocIndex)}">

                <input type="hidden"
                    name="app_doc_path[]"
                    value="${safeAppDocLink}">

                <input type="hidden"
                    name="cons_doc_path[]"
                    value="${safeConsDocLink}">

                ${safeName}

            </td>

            <!-- CC NUMBER -->
            <td>
                ${safeCCNo}
            </td>

            <!-- FIRST ISSUE -->
            <td>
                <input type="text"
                    class="form-control"
                    name="staff_cc_first_issue[]"
                    value="${safeFirstIssue}"
                    readonly>
            </td>

            <!-- VALIDITY FROM -->
            <td>
                <input type="text"
                    class="form-control"
                    name="staff_cc_validity_from[]"
                    value="${safeValidityFrom}"
                    readonly>
            </td>

            <!-- VALIDITY TO -->
            <td>
                <input type="text"
                    class="form-control"
                    name="staff_cc_validity_to[]"
                    value="${safeValidityTo}"
                    readonly>
            </td>

            <!-- DOCUMENT LINKS -->
            <td>
                <div class="file-link">

                    ${appDocLink
                ? `
                                <a href="${safeAppDocLink}"
                                    target="_blank"
                                    class="app-doc-link">

                                    <i class="fa fa-file-pdf-o"
                                        style="color:red;"></i>

                                    ${safeAppDocName}

                                </a>
                            `
                : ""
            }

                    ${consDocLink
                ? `
                                <br>

                                <a href="${safeConsDocLink}"
                                    target="_blank"
                                    class="cons-doc-link">

                                    <i class="fa fa-file-pdf-o"
                                        style="color:red;"></i>

                                    ${safeConsDocName}

                                </a>
                            `
                : ""
            }

                </div>
            </td>

            <!-- REMOVE BUTTON -->
            <td>

                <button type="button"
                    class="btn btn-danger remove-qc-staff">

                    🗑 Remove

                </button>

                <input type="hidden"
                    name="qc_removed[]"
                    value="0">

            </td>

        </tr>
    `;


        // ========================================================
        // 4. CHECK WHETHER STAFF RECORD ALREADY EXISTS
        // ========================================================

        let $existingRow = $();

        if (savedStaffId) {

            $existingRow = $("#staffqc-records tr.staffqc-record")
                .filter(function () {

                    let currentId = $(this)
                        .find("input[name='staffqc_id[]']")
                        .val();

                    return String(currentId) === String(savedStaffId);

                });

        }


        // ========================================================
        // 5. REPLACE EXISTING ROW OR APPEND NEW ROW
        // ========================================================

        if ($existingRow.length > 0) {

            $existingRow.replaceWith(row);

        } else {

            $("#staffqc-records").append(row);

        }


        // ========================================================
        // 6. UPDATE SERIAL NUMBERS
        // ========================================================

        updateQCStaffSerialNumbers();


        // ========================================================
        // 7. UPDATE TOTAL QC / QSC FEE
        // ========================================================

        updateQCStaffTotalFee();

    }

    function formatDateDisplay(value) {

        if (!value) return "";

        let parts = String(value).split(/[-/]/);

        if (parts.length !== 3) return value;

        // YYYY-MM-DD
        if (parts[0].length === 4) {
            return `${parts[2].padStart(2, "0")}/${parts[1].padStart(2, "0")}/${parts[0]}`;
        }

        // DD-MM-YYYY or DD/MM/YYYY
        return `${parts[0].padStart(2, "0")}/${parts[1].padStart(2, "0")}/${parts[2]}`;
    }

    // $(document).on("click", "#cancel_qc", function () {
    //     $("#staffqc_datasection").stop(true, true).slideUp();
    // });

    // ============================================================
    // GET NEXT QC / QSC DOCUMENT AND ROW INDEX
    // ============================================================

    function getNextQCStaffIndex() {

        let maxIndex = 0;

        $("#staffqc-records tr.staffqc-record").each(function () {

            let index = parseInt($(this).attr("data-row-index")) || 0;

            if (index > maxIndex) {
                maxIndex = index;
            }

        });

        return maxIndex + 1;
    }


    function updateQCStaffSerialNumbers() {

        $("#staffqc-records tr.staffqc-record").each(function (index) {

            $(this).find("td.sno").text(index + 1);

        });

    }


    // ============================================================
    // CALCULATE TOTAL QC/QSC FEE
    // ============================================================
    function updateQCStaffTotalFee() {

        let totalFee = 0;

        $("#staffqc-records tr.staffqc-record").each(function () {

            let $row = $(this);

            // Existing/draft row
            let isExisting = $row.attr("data-existing") === "1";

            // Existing alteration records are FREE
            if (isExisting) {
                return;
            }

            let category = $row
                .find('input[name="staffqc_category[]"]')
                .val();

            category = $.trim(category).toUpperCase();

            if (category === "QC") {
                totalFee += 15000;
            }
            else if (category === "QSC") {
                totalFee += 25000;
            }
        });


        // Remove previous fee row
        $("#staffqc-records tr.staffqc-total-fee").remove();


        // No NEW staff = no fee
        if (totalFee <= 0) {
            return;
        }


        let feeRow = `
        <tr class="staffqc-total-fee">

            <td colspan="7" class="fw-bold text-end">
                Fees
            </td>

            <td>
                <span class="btn btn-primary">
                    ₹ ${totalFee.toLocaleString("en-IN")}
                </span>
            </td>

        </tr>
    `;

        $("#staffqc-records").append(feeRow);
    }

    // ============================================================
    // REMOVE QC / QSC STAFF
    // ============================================================

    $(document).on("click", ".remove-qc-staff", function (e) {

        e.preventDefault();

        let $row = $(this).closest("tr.staffqc-record");

        let staffId = $row.find("input[name='staffqc_id[]']").val()
            || $row.attr("data-id");

        let ccNo = $row.find("input[name='staff_cc_no[]']").val();

        let applicationId = $("#qc_application_name").val()
            || $("input[name='record_id']").val();


        Swal.fire({

            title: "Are you sure?",
            text: "You want to remove this QC staff record?",
            icon: "warning",

            width: 450,

            showCancelButton: true,

            confirmButtonColor: "#d33",
            cancelButtonColor: "#3085d6",

            confirmButtonText: "Yes, remove it!",
            cancelButtonText: "Cancel",

            reverseButtons: true

        }).then((result) => {

            if (!result.isConfirmed) {
                return;
            }


            // ====================================================
            // NEW UNSAVED ROW
            // ====================================================

            if (!staffId) {

                $row.remove();

                updateQCStaffSerialNumbers();
                updateQCStaffTotalFee();

                Swal.fire({
                    title: "Removed!",
                    text: "QC staff record removed successfully.",
                    icon: "success",
                    timer: 1500,
                    showConfirmButton: false
                });

                return;
            }


            // ====================================================
            // EXISTING SAVED ROW - UPDATE FLAG TO 0
            // ====================================================

            $.ajax({

                url: BASE_URL + "/remove-qc-staff",

                type: "POST",

                data: {
                    _token: $('meta[name="csrf-token"]').attr("content"),
                    staff_id: staffId,
                    application_id: applicationId,
                    cc_no: ccNo
                },

                beforeSend: function () {

                    $row.find(".remove-qc-staff")
                        .prop("disabled", true)
                        .text("Removing...");

                },

                success: function (response) {

                    if (response.status) {

                        $row.remove();

                        updateQCStaffSerialNumbers();
                        updateQCStaffTotalFee();

                        Swal.fire({
                            title: "Removed!",
                            text: response.message || "QC staff removed successfully.",
                            width: 450,
                            icon: "success",
                            timer: 1500,
                            showConfirmButton: false
                        });

                    } else {

                        Swal.fire({
                            title: "Unable to remove!",
                            text: response.message || "QC staff could not be removed.",
                            icon: "error",
                            width: 450,
                        });

                        $row.find(".remove-qc-staff")
                            .prop("disabled", false)
                            .text("🗑 Remove");

                    }

                },

                error: function (xhr) {

                    console.error(xhr.responseText);

                    Swal.fire({
                        title: "Error!",
                        text: "Unable to remove QC staff. Please try again.",
                        icon: "error"
                    });

                    $row.find(".remove-qc-staff")
                        .prop("disabled", false)
                        .text("🗑 Remove");

                }

            });

        });

    });

    // ============================================================
    // PAGE LOAD
    // ============================================================

    $(document).ready(function () {

        // Calculate fee for existing draft QC/QSC records
        updateQCStaffTotalFee();

    });


    // ============================================================
    // RESET QC/QSC FORM
    // ============================================================

    function resetQCStaffForm() {

        let $section =
            $("#staffqc_datasection");


        // Clear text fields
        $section
            .find("input[type='text']")
            .val("");


        // Clear select
        $section
            .find("select")
            .val("");


        // Clear document indexes
        $section
            .find(".app_doc")
            .val("");


        $section
            .find(".cons_doc")
            .val("");


        // Clear errors
        $section
            .find(".text-danger")
            .text("");


        // Clear file inputs
        $section
            .find('input[type="file"]')
            .val("");

    }
    // ------------------------

    function generateQCCode() {
        return $('#staffqc-container tr.staffqc-fields').length + 1;
    }
    $(document).on("click", ".verify_competency_btn", function (event) {
        event.preventDefault();
        checkCompetencyCertificate($(this));
    });

    function checkCompetencyCertificate($button) {

        if (!$button || !$button.length) return;

        let $section = $button.closest(
            "#proprietor-sectionfresh, #partnersfill-section, #directorfill-section"
        );

        //  alert($section.length); // 1 = found, 0 = not found
        // alert($section.attr('id') || 'Section not found');

        if (!$section.length) {
            console.error("Competency section not found for Verify button.");
            return;
        }

        let certificate_no = $section.find('input[name="competency_certificate_number[]"]').first().val();
        let dateof_issue = $section.find('input[name="competency_certificate_first_issue[]"]').first().val();
        let valid_from = $section.find('input[name="competency_certificate_validity_from[]"]').first().val();
        let valid_to = $section.find('input[name="competency_certificate_validity_to[]"]').first().val();

        let $result = $section.find(".competency_exp_result");

        if (!$result.length) {
            $result = $('<div class="competency_exp_result mt-3"></div>');
            $button.closest(".col-12").parent().after($result);
        }

        if (!certificate_no || !dateof_issue || !valid_from || !valid_to) {
            $result.html(`
            <div class="alert alert-warning">
                Please enter CC Number, First Issue Date, Validity From and Validity To.
            </div>
        `);
            return;
        }

        $.ajax({
            url: BASE_URL + "/check-competency-certificate",
            type: "POST",
            data: {
                _token: $('meta[name="csrf-token"]').attr("content"),
                certificate_no: certificate_no,
                dateof_issue: dateof_issue,
                valid_from: valid_from,
                valid_to: valid_to
            },

            beforeSend: function () {
                $button.prop("disabled", true).text("Verifying...");
                $result.html('<div class="text-info">Checking certificate...</div>');
            },

            success: function (response) {
                if (response.status === true && response.data) {
                    let data = response.data;

                    $result.html(`
                    <div class="competency-result-box">
                        <div class="competency-result-title">
                            Supervisor Competency Certificate Details
                        </div>
                        <span class="competency-verified">✓ Certificate Verified</span>
                        <div class="row">
                            <div class="col-md-3 competency-item">
                                <span class="competency-label">Employee Type</span>
                                <span class="competency-value">${data.emp_type ?? '-'}</span>
                            </div>
                            <div class="col-md-3 competency-item">
                                <span class="competency-label">Licence Category</span>
                                <span class="competency-value">${data.emp_type === 'emp_cate' ? (data.emp_cate ?? '-') : '-'}</span>
                            </div>
                            <div class="col-md-3 competency-item">
                                <span class="competency-label">Organisation Name</span>
                                <span class="competency-value">${data.org_name ?? '-'}</span>
                            </div>
                            <div class="col-md-3 competency-item">
                                <span class="competency-label">Designation</span>
                                <span class="competency-value">${data.designation ?? '-'}</span>
                            </div>
                            <div class="col-md-6 competency-item">
                                <span class="competency-label">Address</span>
                                <span class="competency-value">${data.org_address ?? '-'}</span>
                            </div>
                            <div class="col-md-6 competency-item">
                                <span class="competency-label">Nature of Work</span>
                                <span class="competency-value">${data.nature_work ?? '-'}</span>
                            </div>
                            <div class="col-md-3 competency-item">
                                <span class="competency-label">Voltage Level</span>
                                <span class="competency-value">${data.voltage_level ?? '-'}</span>
                            </div>
                            <div class="col-md-3 competency-item">
                                <span class="competency-label">Transformer (kVA)</span>
                                <span class="competency-value">${data.voltage_level != 'up_to_650v' ? (data.transformer_kva ?? '-') : '-'}</span>
                            </div>
                            <div class="col-md-3 competency-item">
                                <span class="competency-label">From Date</span>
                                <span class="competency-value">${data.from_date ?? '-'}</span>
                            </div>

                            <div class="col-md-3 competency-item">
                                <span class="competency-label">To Date</span>
                                <span class="competency-value">${data.to_date ?? '-'}</span>
                            </div>

                            <div class="col-md-4 competency-item">
                                <div class="competency-experience">
                                    <span class="competency-label">Total Experience</span>
                                    <span class="competency-value">${data.total_exp ?? '-'}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                `);
                } else {
                    $result.html(`
                    <div class="alert alert-warning mt-3">
                        ${response.message ?? 'Certificate not found.'}
                    </div>
                `);
                }
            },

            error: function (xhr) {
                console.log(xhr.responseText);
                $result.html(`
                <div class="alert alert-danger">
                    Unable to check certificate.
                </div>
            `);
            },

            complete: function () {
                $button.prop("disabled", false).text("Verify");
            }
        });
    }
    // remove qc---------
    $(document).on("click", ".remove_qc_staff", function () {

        $(this).closest("tr").remove();

        $("#staffqc-records tr.staffqc-record").each(function (index) {
            $(this).find("td:first").text(index + 1);
        });

    });

    $(document).on("click", "#cancel_qc", function () {

        const $section = $('#staffqc_datasection');

        // Clear all inputs
        $section.find('input').each(function () {
            const type = (this.type || '').toLowerCase();

            if (type === 'file') {
                this.value = '';
            } else if (type === 'checkbox' || type === 'radio') {
                this.checked = false;
            } else {
                $(this).val('');
            }
        });

        // Restore default category
        $section.find('input[name="staffqc_category[]"]').val('QC');

        // Clear validation messages
        $section.find(
            '.staff-cc-error, .staff-first-issue-error, ' +
            '.staff-validity-from-error, .staff-validity-to-error, ' +
            '.staff-verify-error, .qc-staff-errors, ' +
            '.app_doc_upload_error, .cons_doc_upload_error, .upload-error'
        ).text('');

        // Clear certificate holder and previews
        $('#certificate-holder-name').text('');
        $section.find('.file-link').empty();

        // Reset buttons
        $('#save_qc').prop('disabled', true);

        $section.find('.upload-btn')
            .prop('disabled', false)
            .html('<i class="fa fa-upload"></i> Upload');

        // Smoothly close upload section, then close the entire form
        $('#qc_upload_section').stop(true, true).slideUp(200, function () {
            $section.stop(true, true).slideUp(350);
        });
    });


    function calculateQCStaffFee() {

        let totalFee = 0;

        $("#staffqc-records .staffqc-record").each(function () {

            let category = $(this)
                .find("input[name='staffqc_category[]']")
                .val();

            category = $.trim(category).toUpperCase();

            if (category === "QC") {
                totalFee += 15000;
            }
            else if (category === "QSC") {
                totalFee += 25000;
            }
        });

        $("#qc-total-fee").text(
            "₹" + totalFee.toLocaleString("en-IN")
        );
    }

    // verify other staff certificate
    $(document).on('click', '.verify-otherstaff', function () {

        let $button = $(this);
        let $row = $button.closest('tr.staff-fields');

        let $ccColumn = $row.find('.cc_number').closest('.cc-column');

        $ccColumn.find('.error').empty();

        $ccColumn.find('.competency_verify_result')
            .removeClass('text-danger text-success')
            .text('');

        // Remove dynamically generated duplicate errors
        $ccColumn.find('.staff-validation-error').remove();

        let $holderColumn = $row.find(".certificate-holder-column");

        // ==================================================
        // GET VALUES ONLY FROM CURRENT ROW
        // ==================================================

        let certificateNo =
            ($row.find('.cc_number').val() || '').trim();

        let dateofIssue =
            $row.find('.cc_firstissue').val() || '';

        let validFrom =
            $row.find('.cc_validity_from').val() || '';

        let validTo =
            $row.find('.cc_validity_to').val() || '';

        let $result =
            $row.find('.competency_verify_result');

        let $holder =
            $row.find('.certificate-holder');

        let $holderInput =
            $row.find('input.certificate_holder_name_others');


        // ==================================================
        // CLEAR ONLY CURRENT ROW
        // ==================================================

        $result
            .removeClass('text-success text-danger')
            .text('');

        $holder
            .removeClass('text-success text-danger')
            .text('');

        $holderInput.val('');


        let holderName = (
            $row.find(".certificate_holder_name_others").val() || ""
        ).trim();

        if (holderName !== "") {

            $holderColumn.find(".holder-name-error").remove();

            $button.removeClass("btn-danger");

        } else {

            $holderColumn.find(".holder-name-error").remove();

            $holderColumn.append(
                '<span class="holder-name-error text-danger d-block mt-1">' +
                'Certificate holder name is missing. Please verify first.' +
                '</span>'
            );
        }


        // ==================================================
        // VALIDATION
        // ==================================================

        if (certificateNo === '') {

            $result
                .addClass('text-danger')
                .text('Please enter Competency Certificate Number.');

            $row.find('.cc_number').focus();

            return;
        }


        if (dateofIssue === '') {

            $result
                .addClass('text-danger')
                .text('Please select Certificate First Issue date.');

            $row.find('.cc_firstissue').focus();

            return;
        }


        if (validFrom === '') {

            $result
                .addClass('text-danger')
                .text('Please select Certificate Validity From date.');

            $row.find('.cc_validity_from').focus();

            return;
        }


        if (validTo === '') {

            $result
                .addClass('text-danger')
                .text('Please select Certificate Validity To date.');

            $row.find('.cc_validity_to').focus();

            return;
        }


        let originalText = $button.text();

        $button
            .prop('disabled', true)
            .text('Verifying...');


        $.ajax({

            url: BASE_URL + "/otherstaffcheck",

            type: "POST",

            data: {

                _token:
                    $('meta[name="csrf-token"]').attr("content"),

                certificate_no:
                    certificateNo,

                dateof_issue:
                    dateofIssue,

                valid_from:
                    validFrom,

                valid_to:
                    validTo
            },


            success: function (response) {

                if (response.status === true) {

                    let holderName =
                        (response.certificate_holder_name_others || '').trim();


                    // ==================================================
                    // UPDATE ONLY CURRENT ROW HOLDER NAME
                    // SHOW GREEN ONLY AFTER SUCCESS
                    // ==================================================

                    if (holderName !== '') {

                        $holder
                            .text(holderName)
                            .removeClass('text-danger')
                            .addClass('text-success');

                        $holderInput.val(holderName);

                        $holderColumn.find('.holder-name-error').remove();

                        $button.removeClass('btn-danger');

                    } else {

                        $holder
                            .removeClass('text-success text-danger')
                            .text('');

                        $holderInput.val('');
                    }


                    // ==================================================
                    // UPDATE ONLY CURRENT ROW RESULT
                    // ==================================================

                    $result
                        .removeClass('text-danger')
                        .addClass('text-success')
                        .text(response.message);


                    // ==================================================
                    // APPLICATION ID HANDLING
                    // ==================================================

                    let $applicationId =
                        $row.find('.certificate_application_id');

                    if ($applicationId.length === 0) {

                        $row.append(
                            '<input type="hidden" ' +
                            'class="certificate_application_id" ' +
                            'name="certificate_application_id[]" ' +
                            'value="' +
                            (response.application_id || '') +
                            '">'
                        );

                    } else {

                        $applicationId.val(
                            response.application_id || ''
                        );
                    }


                } else {

                    // ==================================================
                    // VERIFICATION FAILED
                    // ==================================================

                    $holder
                        .removeClass('text-success text-danger')
                        .text('');

                    $holderInput.val('');

                    $result
                        .removeClass('text-success')
                        .addClass('text-danger')
                        .text(
                            response.message ||
                            'Staff Certificate details are not valid.'
                        );
                }
            },


            error: function (xhr) {

                $holder
                    .removeClass('text-success text-danger')
                    .text('');

                $holderInput.val('');

                let message =
                    'Unable to verify certificate.';

                if (
                    xhr.responseJSON &&
                    xhr.responseJSON.message
                ) {
                    message =
                        xhr.responseJSON.message;
                }

                $result
                    .removeClass('text-success')
                    .addClass('text-danger')
                    .text(message);
            },


            complete: function () {

                $button
                    .prop('disabled', false)
                    .text(originalText);
            }

        });

    });
    $(document).on('click', '.verify-otherstaff_old', function () {

        let $button = $(this);
        let $row = $button.closest('tr.staff-fields');

        let $ccColumn = $row.find('.cc_number').closest('.cc-column');

        $ccColumn.find('.error').empty();
        $ccColumn.find('.competency_verify_result')
            .removeClass('text-danger text-success')
            .text('');

        // Remove dynamically generated duplicate errors
        $ccColumn.find('.staff-validation-error').remove();


        let $holderColumn = $row.find(".certificate-holder-column");

        // ==================================================
        // GET VALUES ONLY FROM CURRENT ROW
        // ==================================================

        let certificateNo =
            ($row.find('.cc_number').val() || '').trim();

        let dateofIssue =
            $row.find('.cc_firstissue').val() || '';

        let validFrom =
            $row.find('.cc_validity_from').val() || '';

        let validTo =
            $row.find('.cc_validity_to').val() || '';

        let $result =
            $row.find('.competency_verify_result');

        let $holder =
            $row.find('.certificate-holder');

        let $holderInput =
            $row.find('input.certificate_holder_name_others');


        // ==================================================
        // CLEAR ONLY CURRENT ROW
        // ==================================================

        $result
            .removeClass('text-success text-danger')
            .text('');

        $holder.text('');

        $holderInput.val('');


        let holderName = (
            $row.find(".certificate_holder_name_others").val() || ""
        ).trim();

        if (holderName !== "") {

            $holderColumn.find(".holder-name-error").remove();

            $(this).removeClass("btn-danger");

        } else {

            $holderColumn.find(".holder-name-error").remove();

            $holderColumn.append(
                '<span class="holder-name-error text-danger d-block mt-1">' +
                'Certificate holder name is missing. Please verify first.' +
                '</span>'
            );
        }


        // ==================================================
        // VALIDATION
        // ==================================================

        if (certificateNo === '') {

            $result
                .addClass('text-danger')
                .text('Please enter Competency Certificate Number.');

            $row.find('.cc_number').focus();

            return;
        }


        if (dateofIssue === '') {

            $result
                .addClass('text-danger')
                .text('Please select Certificate First Issue date.');

            $row.find('.cc_firstissue').focus();

            return;
        }


        if (validFrom === '') {

            $result
                .addClass('text-danger')
                .text('Please select Certificate Validity From date.');

            $row.find('.cc_validity_from').focus();

            return;
        }

        if (validTo === '') {

            $result
                .addClass('text-danger')
                .text('Please select Certificate Validity To date.');

            $row.find('.cc_validity_to').focus();

            return;
        }

        let originalText = $button.text();

        $button
            .prop('disabled', true)
            .text('Verifying...');

        $.ajax({

            url: BASE_URL + "/otherstaffcheck",

            type: "POST",

            data: {

                _token:
                    $('meta[name="csrf-token"]').attr("content"),

                certificate_no:
                    certificateNo,

                dateof_issue:
                    dateofIssue,

                valid_from:
                    validFrom,

                valid_to:
                    validTo
            },

            success: function (response) {

                if (response.status === true) {

                    let holderName =
                        (response.certificate_holder_name_others || '').trim();


                    // ==================================================
                    // UPDATE ONLY CURRENT ROW <p>
                    // ==================================================

                    $holder
                        .text(holderName)
                        .removeClass('text-danger')
                        .addClass('text-success');

                    // Hide the missing-holder-name error once the name is displayed
                    if (holderName !== '') {
                        $holderColumn.find('.holder-name-error').remove();
                        $row.find('.verify-otherstaff').removeClass('btn-danger');
                    }

                    // ==================================================
                    // UPDATE ONLY CURRENT ROW HIDDEN INPUT
                    // ==================================================

                    $holderInput
                        .val(holderName);

                    $result
                        .removeClass('text-danger')
                        .addClass('text-success')
                        .text(response.message);

                    let $applicationId = $row.find('.certificate_application_id');

                    if ($applicationId.length === 0) {

                        $row.append(
                            '<input type="hidden" ' +
                            'class="certificate_application_id" ' +
                            'name="certificate_application_id[]" ' +
                            'value="' +
                            (response.application_id || '') +
                            '">'
                        );

                    } else {

                        $applicationId.val(
                            response.application_id || ''
                        );
                    }

                } else {
                    $holder.text('');

                    $holderInput.val('');

                    $result
                        .removeClass('text-success')
                        .addClass('text-danger')
                        .text(response.message || 'Staff Certificate details are not valid.');
                }
            },

            error: function (xhr) {

                $holder.text('');

                $holderInput.val('');

                let message =
                    'Unable to verify certificate.';

                if (
                    xhr.responseJSON &&
                    xhr.responseJSON.message
                ) {
                    message =
                        xhr.responseJSON.message;
                }

                $result
                    .removeClass('text-success')
                    .addClass('text-danger')
                    .text(message);
            },

            complete: function () {

                $button
                    .prop('disabled', false)
                    .text(originalText);
            }

        });

    });


    function showStaffCertificateError($row, message) {
        // Remove errors generated dynamically by JavaScript
        $row.find('.staff-validation-error').remove();

        // Use only the existing verification message element
        $row.find('.competency_verify_result')
            .removeClass('text-success')
            .addClass('text-danger')
            .text(message);
    }


    $(document).on("keydown", "#bank_amount", function (e) {

        // Allow control keys
        if (
            ["Backspace", "Delete", "Tab", "ArrowLeft", "ArrowRight", "Home", "End"].includes(e.key) ||
            e.ctrlKey || e.metaKey
        ) {
            return;
        }

        // Allow only digits
        if (!/^[0-9]$/.test(e.key)) {
            e.preventDefault();
            return;
        }

        // Maximum 5 digits
        if (this.value.length >= 5 && this.selectionStart === this.selectionEnd) {
            e.preventDefault();
        }
    });
    // ----------------------date function for all-----------
    // ========================================================
    // DATE VALIDATION - MINIMUM 01-01-1952
    // ========================================================


});