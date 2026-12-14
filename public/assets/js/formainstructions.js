
let competencyModal = null;

$(document).ready(function () {

    if ($("#appl_type").val() === "N") {

        const modalElement = document.getElementById(
            "competencyInstructionsModal"
        );

        if (!modalElement) {
            console.error("Competency instructions modal not found.");
            return;
        }

        competencyModal = new bootstrap.Modal(modalElement, {
            backdrop: "static",
            keyboard: false
        });

        loadInstructions();
    }
});


// ==========================================
// LOAD INSTRUCTIONS AND OPEN MODAL
// ==========================================

async function loadInstructions() {

    let modalBody = document.getElementById("instructionContent");

    if (!modalBody) return;

    modalBody.innerHTML =
        '<p class="text-muted">Loading instructions...</p>';

    // Open modal
    competencyModal.show();

    try {

        let instructionResponse = await $.ajax({
            url: BASE_URL + "/licences/getFormInstruction",
            type: "POST",
            data: {
                appl_type: $("#appl_type").val() || "N",
                licence_code: $("#license_name").val() || "EA",
                _token: $('meta[name="csrf-token"]').attr("content")
            }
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

                    let converter = new QuillDeltaToHtmlConverter(
                        delta.ops,
                        {
                            inlineStyles: true,
                            multiLineParagraph: false,
                            listItemTag: "li",
                            paragraphTag: "p"
                        }
                    );

                    let html = converter.convert();

                    html = html.replace(
                        /@(\s*)(\(|\uFF08)/g,
                        "$1$2"
                    );

                    html = html.replace(
                        /<(li|p)([^>]*)>@(\s*)(\(|\uFF08)/gi,
                        "<$1$2>$3$4"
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

        console.error("Instruction loading error:", err);

        modalBody.innerHTML =
            '<p class="text-danger">Unable to load instructions.</p>';
    }
}


// ==========================================
// PROCEED: VALIDATE AND CLOSE MODAL
// ==========================================

$(document).on("click", "#proceedPayment", function () {

    if (!$("#declaration-agree-renew").is(":checked")) {

        $("#declaration-error-renew")
            .removeClass("d-none");

        return;
    }

    $("#declaration-error-renew").addClass("d-none");

    if (competencyModal) {
        competencyModal.hide();
    }
});


// ==========================================
// CHECKBOX CHANGE: HIDE ERROR
// ==========================================

$(document).on("change", "#declaration-agree-renew", function () {

    if ($(this).is(":checked")) {
        $("#declaration-error-renew").addClass("d-none");
    }
});
