$(document).ready(function () {
    digitization_clModal = new bootstrap.Modal(
        document.getElementById("digitization_cl"),
        {
            backdrop: "static",
            keyboard: false,
        },
    );

    competencyModal = new bootstrap.Modal(
        document.getElementById("competencyInstructionsModal"),
        {
            backdrop: "static",
            keyboard: false,
        },
    );

    let path = window.location.pathname;

    if (path === "/apply-form-s_d") {
        $("#qc_section").show();
    } else {
        $("#qc_section").hide();
    }

    digitization_clModal.show();

    $('input[name="qc_det"]').on("change", function () {
        if ($(this).val() === "yes") {
            $("#qc_details").slideDown();
        } else {
            $("#qc_details").slideUp();

            $("#cl_type").val("0");
            $('input[name="licence_no"]').val("");
            $('input[name="contractor_name"]').val("");
            $('input[name="qc_doc"]').val("");
        }
    });
});

async function loadInstructions() {
    let modalBody = document.getElementById("instructionContent");

    if (modalBody) {
        modalBody.innerHTML =
            '<p class="mb-0 text-muted">Loading instructions...</p>';
    }

    try {
        let instructionResponse = await $.ajax({
            url: BASE_URL +"/licences/getFormInstruction",
            type: "POST",

            data: {
                appl_type: $("#appl_type").val() || "N",

                licence_code: $("#license_name").val() || "EA",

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
