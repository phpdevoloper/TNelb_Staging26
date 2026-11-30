$(document).on("submit", "#addequipment", function (e) {
    e.preventDefault();

    // alert('111');

    // Clear previous errors
    $(".text-danger").addClass("d-none").text("");

    let formData = new FormData(this);

    $.ajax({
        // url: "{{ route('equipment.store') }}",

        url: BASE_URL + "/admin/equipment/operations",
        type: "POST",
        data: formData,
        contentType: false,
        processData: false,
        headers: {
            "X-CSRF-TOKEN": $('meta[name="csrf-token"]').attr("content"),
        },
        success: function (res) {
            Swal.fire({
                icon: "success",
                title: "Success",
                text: res.message,
            });

            // Close modal
            $("#addsmsModal").modal("hide");

            // Reset form
            $("#addequipment")[0].reset();

            // Build new row
            let rowCount = $("#style-3 tbody tr").length + 1;

            let statusBadge =
                res.data.status == 1
                    ? `<span class="badge outline-badge-success">Active</span>`
                    : `<span class="badge outline-badge-danger">Inactive</span>`;

            let newRow = `
        <tr>
            <td class="text-center">${rowCount}</td>
            <td>${res.data.licence_name}</td>
            
            <td>${res.data.equip_name}</td>
            <td>${res.data.equipment_type}</td>
            
            <td class="text-center">${res.data.created_at}</td>
            <td class="text-center">${statusBadge}</td>
            <td class="text-center"> <button class="btn btn-danger" id="{{ $index +1 }}">
                                                            Delete</button>
            </td>
        </tr>
    `;

            // Append to table
            $("#style-3 tbody").append(newRow);
        },

        error: function (xhr) {
            if (xhr.status === 422) {
                let errors = xhr.responseJSON.errors;

                if (errors.equip_licence_name) {
                    $(".error-form_cate")
                        .removeClass("d-none")
                        .text(errors.equip_licence_name[0]);
                }

                if (errors.equipment_type) {
                    $(".error-equipment_type")
                        .removeClass("d-none")
                        .text(errors.equipment_type[0]);
                }

                if (errors.equip_name) {
                    $(".error-cer_val")
                        .removeClass("d-none")
                        .text(errors.equip_name[0]);
                }
            } else {
                Swal.fire("Error", "Something went wrong", "error");
            }
        },
    });
});

// ----------------Formmodule--------------------------------
// ----------short code---------------
$(document).on("keyup", "#module_name", function () {
    let text = $(this).val().trim();

    if (text === "") {
        $("#module_code").val("");
        return;
    }

    let words = text.split(/\s+/);
    let code = "";

    words.forEach((word) => {
        code += word.charAt(0).toUpperCase();
    });

    $("#module_code").val(code);
});


// -------------------sms--------------------------------
$(document).on("submit", "#addsmstempl", function (e) {

    e.preventDefault();

    let form = this;
    let formData = new FormData(form);

    let $btn = $("#saveSmsTemplate");

    // Clear errors
    $(".error-templ_id, .error-templ_msg")
        .addClass("d-none")
        .text("");

    $btn.prop("disabled", true).text("Saving...");

    $.ajax({

        url: BASE_URL + "/admin/addsmstempl/storetempl",
        type: "POST",
        data: formData,

        contentType: false,
        processData: false,

        headers: {
            "X-CSRF-TOKEN": $('meta[name="csrf-token"]').attr("content")
        },

        success: function (res) {

            Swal.fire({
                icon: "success",
                title: "Success",
                text: res.message,
                timer: 1500,
                showConfirmButton: false
            });

            // Close modal
            $("#addsmsModal").modal("hide");

            // Reset form
            form.reset();

            // Remove empty row
            $("#style-3 tbody tr.text-muted").remove();

            let rowCount = $("#style-3 tbody tr").length + 1;

            let statusBadge = res.data.status == 1
                ? `<span class="badge outline-badge-success">Active</span>`
                : `<span class="badge outline-badge-danger">Inactive</span>`;

            let checked = res.data.status == 1 ? "checked" : "";

            let $row = $("<tr>");

            $("<td>")
                .addClass("text-center")
                .text(rowCount)
                .appendTo($row);

            $("<td>")
                .text(res.data.title)
                .appendTo($row);

            $("<td>")
                .text(res.data.templ_id)
                .appendTo($row);

            $("<td>")
                .text(res.data.templ_msg)
                .appendTo($row);

            $("<td>")
                .addClass("text-center")
                .html(statusBadge)
                .appendTo($row);

            $("<td>")
                .addClass("text-center")
                .text(res.data.created_at)
                .appendTo($row);

            let $action = $("<td>").addClass("text-center");

            let $label = $("<label>").addClass("switch");

            $("<input>")
                .attr({
                    type: "checkbox",
                    "data-id": res.data.id
                })
                .addClass("sms-status-toggle")
                .prop("checked", res.data.status == 1)
                .appendTo($label);

            $("<span>")
                .addClass("slider round")
                .appendTo($label);

            $label.appendTo($action);
            $action.appendTo($row);

            $("#style-3 tbody").append($row);

        },

        error: function (xhr) {

            if (xhr.status === 422) {

                let errors = xhr.responseJSON.errors;

                if (errors.templ_id) {
                    $(".error-templ_id")
                        .removeClass("d-none")
                        .text(errors.templ_id[0]);
                }

                if (errors.templ_msg) {
                    $(".error-templ_msg")
                        .removeClass("d-none")
                        .text(errors.templ_msg[0]);
                }

            } else {

                Swal.fire(
                    "Error",
                    xhr.responseJSON?.message || "Something went wrong.",
                    "error"
                );

            }

        },

        complete: function () {

            $btn.prop("disabled", false).html(
                '<i class="fa fa-save"></i> Add'
            );

        }

    });

});


// Insert variable at cursor position
$(document).on("click", ".sms-variable-chip", function () {

    let variable = $(this).attr("data-variable");
    let textarea = $("#templ_msg")[0];

    let start = textarea.selectionStart;
    let end = textarea.selectionEnd;

    let currentText = textarea.value;

    // Insert variable at cursor position
    textarea.value =
        currentText.substring(0, start) +
        variable +
        currentText.substring(end);

    // Set cursor after inserted variable
    let newCursorPosition = start + variable.length;

    textarea.focus();
    textarea.setSelectionRange(newCursorPosition, newCursorPosition);

    // Update character count
    $("#sms-char-count").text(textarea.value.length);
});


// Character counter
$("#templ_msg").on("input", function () {
    $("#sms-char-count").text(this.value.length);
});


// Reset modal when closed
$("#addsmsModal").on("hidden.bs.modal", function () {

    $("#addsmstempl")[0].reset();

    $("#sms-char-count").text("0");

    $(".error-title_id, .error-templ_msg")
        .text("")
        .addClass("d-none");

});

// ------sms title-----------------
$(document).on("submit", "#smstitle", function (e) {

    e.preventDefault();

    let form = this;
    let $submitBtn = $("#saveSmsTitle");

    // Clear previous errors
    $(".error-title_name").addClass("d-none").text("");

    let formData = new FormData(form);

    $submitBtn.prop("disabled", true).text("Saving...");

    $.ajax({

        url: BASE_URL + "/admin/smstitle/storetitle",
        type: "POST",
        data: formData,
        contentType: false,
        processData: false,

        headers: {
            "X-CSRF-TOKEN": $('meta[name="csrf-token"]').attr("content")
        },

        success: function (res) {

            Swal.fire({
                icon: "success",
                title: "Success",
                text: res.message
            });

            // Close modal
            $("#smstitlemoduleFormModal").modal("hide");

            // Reset form
            form.reset();

            // Remove no records row
            $("#style-3 tbody tr.text-muted").remove();

            let rowCount = $("#style-3 tbody tr").length + 1;

            // Build row safely
            let $newRow = $("<tr>");

            $("<td>")
                .addClass("text-center")
                .text(rowCount)
                .appendTo($newRow);

            $("<td>")
                .text(res.data.title_name)
                .appendTo($newRow);

            $("<td>")
                .addClass("text-center")
                .text(res.data.created_at)
                .appendTo($newRow);

            $("#style-3 tbody").append($newRow);

        },

        error: function (xhr) {

            if (xhr.status === 422) {

                let errors = xhr.responseJSON.errors;

                if (errors.title_name) {
                    $(".error-title_name")
                        .removeClass("d-none")
                        .text(errors.title_name[0]);
                }

            } else {

                Swal.fire(
                    "Error",
                    "Something went wrong. Please try again.",
                    "error"
                );

            }

        },

        complete: function () {

            $submitBtn.prop("disabled", false).html(
                '<i class="fa fa-save"></i> Add'
            );

        }

    });

});
// -------------------


// --------- Update SMS Template Status ------------------------------

$(document).on("change", ".sms-status-toggle", function () {

    let checkbox = $(this);
    let smsId = checkbox.data("id");
    let status = checkbox.is(":checked") ? 1 : 0;

    if (status === 0) {

        Swal.fire({
            title: "Are you sure?",
            text: "Do you want to inactivate this SMS Template?",
            icon: "warning",
            showCancelButton: true,
            confirmButtonText: "Yes, Inactivate",
            cancelButtonText: "No",
        }).then((result) => {

            if (result.isConfirmed) {

                updateStatusSms(smsId, status, checkbox);

            } else {

                checkbox.prop("checked", true);

            }

        });

    } else {

        updateStatusSms(smsId, status, checkbox);

    }

});


// --------- AJAX Update SMS Status ------------------------------

function updateStatusSms(smsId, status, checkbox) {

    $.ajax({

        url: BASE_URL + "/admin/sms/updateStatus",

        type: "POST",

        data: {

            _token: $('meta[name="csrf-token"]').attr("content"),

            id: smsId,

            status: status,

        },

        success: function (response) {

            Swal.fire({

                icon: "success",

                title: "Updated",

                text: response.message,

                timer: 1500,

                showConfirmButton: false,

            });

            // Update badge instantly
            let badge = checkbox.closest("tr").find(".badge");

            if (status === 1) {

                badge
                    .removeClass("outline-badge-danger")
                    .addClass("outline-badge-success")
                    .text("Active");

            } else {

                badge
                    .removeClass("outline-badge-success")
                    .addClass("outline-badge-danger")
                    .text("Inactive");

            }

        },

        error: function (xhr) {

            Swal.fire(
                "Error",
                xhr.responseJSON?.message || "Unable to update SMS Template status",
                "error"
            );

            // Rollback toggle on error
            checkbox.prop("checked", !status);

        }

    });

}
// --------------------------------



$(document).on("submit", "#addformmodule", function (e) {
    e.preventDefault();

    // alert('111');

    // Clear previous errors
    $(".text-danger").addClass("d-none").text("");

    let formData = new FormData(this);

    $.ajax({
        // url: "{{ route('equipment.store') }}",

        url: BASE_URL + "/admin/formmodule/storemodule",
        type: "POST",
        data: formData,
        contentType: false,
        processData: false,
        headers: {
            "X-CSRF-TOKEN": $('meta[name="csrf-token"]').attr("content"),
        },
        success: function (res) {
            Swal.fire({
                icon: "success",
                title: "Success",
                text: res.message,
            });

            // location.reload();

            // Close modal
            $("#addmoduleFormModal").modal("hide");

            // Reset form
            $("#addformmodule")[0].reset();

            // Remove "No records found" row if exists
            $("#style-3 tbody tr.text-muted").remove();

            let rowCount = $("#style-3 tbody tr").length + 1;

            let statusBadge =
                res.data.status == 1
                    ? `<span class="badge outline-badge-success">Active</span>`
                    : `<span class="badge outline-badge-danger">Inactive</span>`;

            let newRow = `
                    <tr>
                        <td class="text-center">${rowCount}</td>
                        
                        <td>${res.data.module_name}</td>
                        <td>${res.data.module_code}</td>

                        <td class="text-center">${res.data.created_at}</td>
                        
                    </tr>
                `;

            $("#style-3 tbody").append(newRow);
        },

        error: function (xhr) {
            if (xhr.status === 422) {
                let errors = xhr.responseJSON.errors;

                if (errors.module_name) {
                    $(".error-cer_val")
                        .removeClass("d-none")
                        .text(errors.module_name[0]);
                }

                if (errors.module_code) {
                    $(".error-cer_code")
                        .removeClass("d-none")
                        .text(errors.module_code[0]);
                }
            } else {
                Swal.fire("Error", "Something went wrong", "error");
            }
        },
    });
});


// --------------generate route-------------

$(document).ready(function(){

    function generateFilePath(){

        // alert('111');

        let licenceText = $("#cert_license_id option:selected").text();
        let applType = $("#appl_type").val();

        
        // Get module_code from selected option
        let moduleCode = $("#form_module option:selected").data("code");
        
        
        // 🔥 Store into hidden input
        $("#module_code").val(moduleCode ?? "");

        if(!licenceText || !applType || !moduleCode) return;

        // Licence short code mapping
        let licenceMap = {
            "Electrical Contractor Licence Grade A": "EA",
            "Electrical Contractor Licence Grade B": "EB",
            "Electrical Contractor Licence Grade Super A": "ESA",
            "Electrical Contractor Licence Grade Super B": "ESB"
        };

        let licenceShort = licenceMap[licenceText] ?? "";

        // alert(licenceText);

        if(!licenceShort) return;

        let applText = applType === "N" 
            ? "New_applications" 
            : "Renewal_applications";

        let tempPath = `uploads/temp/${licenceShort}/${applText}/${moduleCode}/`;
        let proPath  = `uploads/prod/${licenceShort}/${applText}/${moduleCode}/`;

        

        $("#filepath_temp").val(tempPath);
        $("#filepath_pro").val(proPath);
    }

    $("#cert_license_id, #appl_type, #form_module")
        .on("change", generateFilePath);

});


// ---------------------------------------------------------------

// ----------------filepath--------------------------------
$(document).on("submit", "#addfilepath", function (e) {
    e.preventDefault();

    // alert('111');

    // Clear previous errors
    $(".text-danger").addClass("d-none").text("");

    let formData = new FormData(this);

    $.ajax({
        // url: "{{ route('equipment.store') }}",

        url: BASE_URL + "/admin/formmodule/storepath",
        type: "POST",
        data: formData,
        contentType: false,
        processData: false,
        headers: {
            "X-CSRF-TOKEN": $('meta[name="csrf-token"]').attr("content"),
        },
        success: function (res) {
            Swal.fire({
                icon: "success",
                title: "Success",
                text: res.message,
                timer: 1500,
                showConfirmButton: false,
            });

            // Close modal correctly
            $("#addsmsModal").modal("hide");

            // Reset form
            $("#addfilepath")[0].reset();

            // Remove "No records found" row if exists
            $("#style-3 tbody tr.text-muted").remove();

            let rowCount = $("#style-3 tbody tr").length + 1;

            let statusBadge =
                res.data.status == 1
                    ? `<span class="badge outline-badge-success">Active</span>`
                    : `<span class="badge outline-badge-danger">Inactive</span>`;

            let newRow = `
        <tr>
            <td class="text-center">${rowCount}</td>
            <td>${res.data.licence_name}</td>
            <td>${res.data.appl_type}</td>
            <td>${res.data.form_module}</td>
            <td>${res.data.filepath_temp}</td>
            <td>${res.data.filepath_pro}</td>
            <td class="text-center">${res.data.created_at}</td>
            <td class="text-center">${statusBadge}</td>
            <td class="text-center">
                <label class="switch">
                    <input type="checkbox"
                        class="equip-status-toggle"
                        data-id="${res.data.id}"
                        ${res.data.status == 1 ? "checked" : ""}>
                    <span class="slider round"></span>
                </label>
            </td>
        </tr>
    `;

            $("#style-3 tbody").append(newRow);
        },

        error: function (xhr) {
            if (xhr.status === 422) {
                let errors = xhr.responseJSON.errors;

                if (errors.cert_license_id) {
                    $(".error-cert_license_id")
                        .removeClass("d-none")
                        .text(errors.cert_license_id[0]);
                }

                if (errors.appl_type) {
                    $(".error-appl_type")
                        .removeClass("d-none")
                        .text(errors.appl_type[0]);
                }

                if (errors.form_module) {
                    $(".error-form_module")
                        .removeClass("d-none")
                        .text(errors.form_module[0]);
                }

                if (errors.filepath_temp) {
                    $(".error-filepath_temp")
                        .removeClass("d-none")
                        .text(errors.filepath_temp[0]);
                }

                if (errors.filepath_pro) {
                    $(".error-filepath_pro")
                        .removeClass("d-none")
                        .text(errors.filepath_pro[0]);
                }
            } else {
                Swal.fire("Error", "Something went wrong", "error");
            }
        },
    });
});

// ---------------------------------------------------------------

$(document).on("change", ".equip-status-toggle", function () {
    let checkbox = $(this);
    let equipId = checkbox.data("id");
    let status = checkbox.is(":checked") ? 1 : 0;

    // 🔴 Ask confirmation ONLY when inactivating
    if (status === 0) {
        Swal.fire({
            title: "Are you sure?",
            text: "Do you want to inactivate this equipment?",
            icon: "warning",
            showCancelButton: true,
            confirmButtonText: "Yes, Inactivate",
            cancelButtonText: "No",
        }).then((result) => {
            if (result.isConfirmed) {
                updateStatus(equipId, status, checkbox);
            } else {
                // ❌ revert toggle
                checkbox.prop("checked", true);
            }
        });
    } else {
        // 🟢 Activate directly (no confirmation)
        updateStatus(equipId, status, checkbox);
    }
});

function updateStatus(equipId, status, checkbox) {
    $.ajax({
        url: BASE_URL + "/admin/equipment/updateStatus",
        type: "POST",
        data: {
            _token: $('meta[name="csrf-token"]').attr("content"),
            id: equipId,
            status: status,
        },
        success: function (response) {
            Swal.fire({
                icon: "success",
                title: "Updated",
                text: response.message,
                timer: 1500,
                showConfirmButton: false,
            });

            // 🔄 Update badge instantly
            let badge = checkbox.closest("tr").find(".badge");

            if (status === 1) {
                badge
                    .removeClass("outline-badge-danger")
                    .addClass("outline-badge-success")
                    .text("Active");
            } else {
                badge
                    .removeClass("outline-badge-success")
                    .addClass("outline-badge-danger")
                    .text("Inactive");
            }
        },
        error: function () {
            Swal.fire("Error", "Unable to update status", "error");

            // rollback toggle on error
            checkbox.prop("checked", !status);
        },
    });
}

// ---------update filepath status------------------------------

$(document).on("change", ".filepath-status-toggle", function () {
    // alert('updateStatusfilepath');
    let checkbox = $(this);
    let fileId = checkbox.data("id");
    let status = checkbox.is(":checked") ? 1 : 0;

    if (status === 0) {
        Swal.fire({
            title: "Are you sure?",
            text: "Do you want to inactivate this Filepath?",
            icon: "warning",
            showCancelButton: true,
            confirmButtonText: "Yes, Inactivate",
            cancelButtonText: "No",
        }).then((result) => {
            if (result.isConfirmed) {
                updateStatusfilepath(fileId, status, checkbox);
            } else {
                checkbox.prop("checked", true);
            }
        });
    } else {
        updateStatusfilepath(fileId, status, checkbox);
    }
});

function updateStatusfilepath(fileId, status, checkbox) {
    // alert('updateStatusfilepath');
    $.ajax({
        url: BASE_URL + "/admin/formmodule/updateStatus",
        type: "POST",
        data: {
            _token: $('meta[name="csrf-token"]').attr("content"),
            id: fileId,
            status: status,
        },
        success: function (response) {
            Swal.fire({
                icon: "success",
                title: "Updated",
                text: response.message,
                timer: 1500,
                showConfirmButton: false,
            });

            // 🔄 Update badge instantly
            let badge = checkbox.closest("tr").find(".badge");

            if (status === 1) {
                badge
                    .removeClass("outline-badge-danger")
                    .addClass("outline-badge-success")
                    .text("Active");
            } else {
                badge
                    .removeClass("outline-badge-success")
                    .addClass("outline-badge-danger")
                    .text("Inactive");
            }
        },
        error: function () {
            Swal.fire("Error", "Unable to update status", "error");

            // rollback toggle on error
            checkbox.prop("checked", !status);
        },
    });
}

// --------------------------------------------------------------------------------------

// ---------update formodule status------------------------------

$(document).on("change", ".formodule-status-toggle", function () {
    // alert('updateStatusfilepath');
    let checkbox = $(this);
    let fileId = checkbox.data("id");
    let status = checkbox.is(":checked") ? 1 : 0;

    if (status === 0) {
        Swal.fire({
            title: "Are you sure?",
            text: "Do you want to inactivate this Form Module?",
            icon: "warning",
            showCancelButton: true,
            confirmButtonText: "Yes, Inactivate",
            cancelButtonText: "No",
        }).then((result) => {
            if (result.isConfirmed) {
                updateStatusformmodule(fileId, status, checkbox);
            } else {
                checkbox.prop("checked", true);
            }
        });
    } else {
        updateStatusformmodule(fileId, status, checkbox);
    }
});

function updateStatusformmodule(fileId, status, checkbox) {
    // alert('updateStatusfilepath');
    $.ajax({
        url: BASE_URL + "/admin/formmodulestatus/updateStatus",
        type: "POST",
        data: {
            _token: $('meta[name="csrf-token"]').attr("content"),
            id: fileId,
            status: status,
        },
        success: function (response) {
            Swal.fire({
                icon: "success",
                title: "Updated",
                text: response.message,
                timer: 1500,
                showConfirmButton: false,
            });

            // 🔄 Update badge instantly
            let badge = checkbox.closest("tr").find(".badge");

            if (status === 1) {
                badge
                    .removeClass("outline-badge-danger")
                    .addClass("outline-badge-success")
                    .text("Active");
            } else {
                badge
                    .removeClass("outline-badge-success")
                    .addClass("outline-badge-danger")
                    .text("Inactive");
            }
        },
        error: function () {
            Swal.fire("Error", "Unable to update status", "error");

            // rollback toggle on error
            checkbox.prop("checked", !status);
        },
    });
}

// --------------------------------------------------------------------------------------
$(document).ready(function () {

    let table = $("#style-3").DataTable({
        pageLength: 10,
        retrieve: true
    });

    // ---------------- Licence Filter ----------------
    let licenceColumn = table.column(1);
    let licences = [];

    licenceColumn.data().each(function (value) {
        let licence = value.trim();

        if ($.inArray(licence, licences) === -1) {
            licences.push(licence);
        }
    });

    licences.sort();

    licences.forEach(function (licence) {
        $(".licenseFilter").append(
            `<option value="${licence}">${licence}</option>`
        );
    });


    // Licence and Application Type filters
$(".licenseFilter, .appl_type").on("change", function () {

    let licence = $(".licenseFilter").val();
    let type = $(".appl_type").val();

    // Filter by Licence - Column 1
    table.column(1).search(
        licence
            ? '^' + $.fn.dataTable.util.escapeRegex(licence) + '$'
            : '',
        true,
        false
    );

    // Filter by Application Type - Column 2
    let typeText = {
        "N": "New",
        "R": "Renewal",
        "D": "Digitisation",
        "A": "Alteration"
    };

    let selectedType = typeText[type] || '';

    table.column(2).search(
        selectedType
            ? '^' + selectedType + '$'
            : '',
        true,
        false
    );

    table.draw();
});

    // ---------------- Combined Filters ----------------
    $(".licenseFilter, .typeFilter").on("change", function () {

        let licence = $(".licenseFilter").val();
        let type = $(".typeFilter").val();

        // Licence column (1)
        table.column(1).search(licence ? '^' + licence + '$' : '', true, false);

        // Application Type column (2)
        table.column(2).search(type ? '^' + type + '$' : '', true, false);

        table.draw();
    });

});