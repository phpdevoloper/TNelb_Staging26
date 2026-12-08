@include('include.header')
<style>
    .height-100 {
        height: 80vh
    }

    .card {
        width: 400px;
        border: none;
        height: 300px;
        box-shadow: 0px 5px 20px 0px #d2dae3;
        z-index: 1;
        display: flex;
        justify-content: center;
        align-items: center
    }

    .card h6 {
        color: red;
        font-size: 20px
    }

    .inputs input {
        width: 40px;
        height: 40px
    }

    input[type=number]::-webkit-inner-spin-button,
    input[type=number]::-webkit-outer-spin-button {
        -webkit-appearance: none;
        -moz-appearance: none;
        appearance: none;
        margin: 0
    }

    .card-2 {
        background-color: #fff;
        padding: 10px;
        width: 350px;
        height: 100px;
        bottom: -50px;
        left: 20px;
        position: absolute;
        border-radius: 5px
    }

    .card-2 .content {
        margin-top: 50px
    }

    .card-2 .content a {
        color: red
    }

    /* .form-control:focus {
        box-shadow: none;
        border: 2px solid red
    } */

    .validate {
        border-radius: 20px;
        height: 40px;
        background-color: #035ab3;
        border: 1px solid #035ab3;
        width: 140px
    }

    .form-group {
        margin-bottom: 0px !important;
    }
</style>


<!-- About section -->

<section class="register-form">
    <div class="auto-container-form">
        <div class="wrapper-box">
            <div class="row">
                <div class=" offset-md-4 col-lg-4 col-12">
                    <div class="card1 register">
                        <div class="mb-3" data-select2-id="14">
                            <div class="card-header-login">
                                <h2>Applicant's Login Form</h2>
                            </div>
                        </div>
                        <form id="login-form" novalidate>
                            <div class="row">
                                <div class="form-group col-md-12">
                                    <label>Enter Mobile Number <span class="text-danger">*</span></label>
                                    <input type="tel" id="phone" name="phone" value=""
                                        class="form-control" placeholder="Enter Phone Number" inputmode="numeric"
                                        autocomplete="tel" maxlength="10">
                                    <span id="phoneError" class="text-danger"></span>
                                </div>

                            </div>

                            <div class="row">
                                <div class="form-group col-md-12">
                                    <label>Enter Date Of Birth <span class="text-danger">*</span></label>
                                    <input type="date" id="dob" name="dob" value=""
                                        class="form-control" placeholder="Enter Date Of Birth">

                                        <h6 class="text text-danger">If your User data is not existing Use this DOB : 01-01-2000  </h6>
                                    <span id="dobError" class="text-danger"></span>
                                </div>

                            </div>

                            <div class="row">

                                <div class="form-group col-md-12">
                                    <img src="{{ captcha_src('flat') }}" alt="CAPTCHA" id="image-captcha">

                                    <a href="javascript:void(0)" id="refresh-captcha" title="Refresh CAPTCHA">
                                        <span class="fas fa-redo-alt align-middle"
                                            style="margin-left: 20px; color:#035ab3;">
                                        </span>
                                    </a>
                                </div>

                                <div class="form-group col-md-12">
                                    <label>Enter CAPTCHA <span class="text-danger">*</span></label>

                                    <input type="text" name="captcha" id="captcha" class="form-control"
                                        placeholder="Enter CAPTCHA" autocomplete="off">

                                    <span id="captchaError" class="text-danger"></span>
                                </div>
                            </div>

                            <div id="loginError" class="text-danger mt-2"></div>

                            <button type="submit">Submit</button>
                        </form>
                        <p class="text-md-right register_title mt-3"> <a href="{{ route('register') }}"
                                style="text-decoration: underline;"> Click to Register </a></p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
<div class="separator50"></div>
<!-- OTP  -->
<!-- OTP Overlay -->
<!-- OTP Overlay -->
<div id="otp-overlay" class="otp-overlay" style="display: none;">

    <div class="otp-modal">

        <h6>Enter the OTP sent to your mobile number.</h6>

        <div class="otp-inputs d-flex justify-content-center">
            @for ($i = 0; $i < 6; $i++)
                <input class="m-2 text-center form-control" type="text" maxlength="1" inputmode="numeric"
                    autocomplete="one-time-code" />
            @endfor
        </div>

        <div class="text-danger text-center mt-2" id="otpError"></div>

        <div class="mt-4">
            <button id="validateBtn" class="btn btn-danger px-4">
                Validate
            </button>
        </div>

    </div>
</div>

<!-- Overlay Background -->
<div id="overlay-bg" class="overlay-bg" style="display: none;"></div>

<footer class="main-footer">

    @include('include.footer')

    <script>
        $(document).ready(function() {

            // OTP input handling
            function OTPInput() {
                const inputs = document.querySelectorAll('.otp-inputs > input');

                inputs.forEach(function(input, index) {

                    input.addEventListener('input', function() {
                        this.value = this.value.replace(/\D/g, '').slice(0, 1);

                        if (this.value !== '' && index < inputs.length - 1) {
                            inputs[index + 1].focus();
                        }
                    });

                    input.addEventListener('keydown', function(event) {
                        if (event.key === 'Backspace' && this.value === '' && index > 0) {
                            inputs[index - 1].focus();
                        }
                    });
                });
            }

            OTPInput();


            // Refresh CAPTCHA
            function refreshCaptcha() {
                $("#image-captcha").attr(
                    "src",
                    "{{ captcha_src('flat') }}?t=" + Date.now()
                );

                $("#captcha").val("");
            }

            $("#refresh-captcha").on("click", function(e) {
                e.preventDefault();
                refreshCaptcha();
                $("#captchaError").text("");
            });


            // Clear errors while typing
            $("#phone").on("input", function() {
                this.value = this.value.replace(/\D/g, "").slice(0, 10);
                $("#phoneError").text("");
            });

            $("#dob").on("input", function() {

                $("#dobError").text("");
            });

            $("#captcha").on("input", function() {
                $("#captchaError").text("");
            });

            $("#phone, #dob, #captcha").on("input change", function () {
                $("#loginError").text("");
            });


            // LOGIN FORM SUBMIT
            $("#login-form").on("submit", function(event) {

                event.preventDefault();
                event.stopPropagation();

                let phone = $("#phone").val().trim();
                let dob = $("#dob").val().trim();
                let captcha = $("#captcha").val().trim();

                $("#phoneError, #captchaError, #dobError ").text("");

                let isValid = true;

                if (phone === "") {
                    $("#phoneError").text("Phone number is required.");
                    isValid = false;
                } else if (!/^[6-9]\d{9}$/.test(phone)) {
                    $("#phoneError").text("Enter a valid 10-digit phone number.");
                    isValid = false;
                }

                if (dob === "") {
                    $("#dobError").text("Date of Birth is required.");
                    isValid = false;
                }

                if (captcha === "") {
                    $("#captchaError").text("CAPTCHA is required.");
                    isValid = false;
                }

                if (!isValid) {
                    return false;
                }

                $.ajax({
                    type: "POST",
                    url: "{{ route('login.check') }}",
                    data: {
                        _token: "{{ csrf_token() }}",
                        phone: phone,
                        dob: dob,
                        captcha: captcha
                    },

                    success: function(response) {
                        if (response.success) {

                            // Clear previous errors
                            $("#otpError").text("");
                            $("#phoneError").text("");

                            // Clear OTP inputs
                            $(".otp-inputs input").val("");

                            // Enable Validate button
                            $("#validateBtn")
                                .prop("disabled", false)
                                .text("Validate");

                            // Open OTP modal
                            $("#otp-overlay, #overlay-bg").fadeIn();

                            // Focus first OTP input
                            $(".otp-inputs input:first").focus();

                            // Display SMS message
                            showOtpToast(response.sms_message);

                            refreshCaptcha();
                        } else {

                            $("#phoneError").text(
                                response.message || "Unable to process login."
                            );
                        }
                    },

                  error: function (xhr) {

                        const response = xhr.responseJSON || {};

                        // Clear previous errors
                        $("#loginError").text("");
                        $("#phoneError").text("");
                        $("#dobError").text("");
                        $("#captchaError").text("");

                        if (response.blocked || xhr.status === 429) {

                            $("#loginError").text(
                                response.message || "Too many incorrect OTP attempts. Please try again later."
                            );

                            $("#otp-overlay, #overlay-bg").fadeOut();

                            $("#validateBtn").prop("disabled", false).text("Validate");
                            $(".otp-inputs input").val("");

                            return;
                        }

                        // Show invalid user or other server validation errors in the form
                        $("#loginError").text(
                            response.message || "Unable to process login. Please try again."
                        );

                        // Refresh CAPTCHA after submission
                        refreshCaptcha();
                    }
                });

                return false;
            });

            function showOtpToast(message) {

                let toastContainer = document.getElementById("otp-toast-container");

                if (!toastContainer) {
                    toastContainer = document.createElement("div");
                    toastContainer.id = "otp-toast-container";

                    toastContainer.style.cssText = `
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 99999;
            width: 350px;
            max-width: calc(100% - 30px);
        `;

                    document.body.appendChild(toastContainer);
                }

                toastContainer.innerHTML = "";

                const toast = document.createElement("div");

                toast.style.cssText = `
        background: #198754;
        color: #fff;
        padding: 16px 40px 16px 16px;
        border-radius: 8px;
        box-shadow: 0 4px 15px rgba(0,0,0,0.2);
        font-size: 14px;
        line-height: 1.6;
        position: relative;
    `;

                const messageDiv = document.createElement("div");

                // Safely display SMS message
                messageDiv.textContent = message;

                const closeBtn = document.createElement("button");

                closeBtn.type = "button";
                closeBtn.textContent = "×";

                closeBtn.style.cssText = `
        position: absolute;
        top: 5px;
        right: 10px;
        background: none;
        border: none;
        color: white;
        font-size: 24px;
        cursor: pointer;
    `;

                closeBtn.addEventListener("click", function() {
                    toast.remove();
                });

                toast.appendChild(closeBtn);
                toast.appendChild(messageDiv);

                toastContainer.appendChild(toast);

                setTimeout(function() {
                    toast.remove();
                }, 30000);
            }
            // VERIFY OTP
            // VERIFY OTP
            // VERIFY OTP
            $("#validateBtn").on("click", function(e) {

                e.preventDefault();

                let otp = "";

                $(".otp-inputs > input").each(function() {
                    otp += $(this).val();
                });

                $("#otpError").text("");

                if (otp.length !== 6) {
                    $("#otpError").text("Please enter a valid 6-digit OTP.");
                    return;
                }

                let $btn = $("#validateBtn");

                // Disable button only while request is processing.
                $btn.prop("disabled", true).text("Verifying...");

                $.ajax({
                    type: "POST",
                    url: "{{ route('login.verify') }}",
                    data: {
                        _token: "{{ csrf_token() }}",
                        otp: otp
                    },

                    success: function(response) {

                        if (response.success) {
                            window.location.href = response.redirect_url;
                        }
                    },

                    error: function(xhr) {

                        const response = xhr.responseJSON || {};
                        const message = response.message || "Invalid OTP. Please try again.";

                        // OTP expired or account blocked
                        if (
                            message.toLowerCase().includes("otp expired") ||
                            response.blocked ||
                            xhr.status === 429
                        ) {

                            // Close OTP modal
                            $("#otp-overlay, #overlay-bg").fadeOut();

                            // Show error below phone input
                            $("#phoneError").text(message);

                            // Clear OTP inputs
                            $(".otp-inputs > input").val("");

                            // Reset button
                            $("#validateBtn")
                                .prop("disabled", false)
                                .text("Validate");

                            return;
                        }

                        // Normal incorrect OTP
                        $("#otpError").text(message);

                        $(".otp-inputs > input").val("");
                        $(".otp-inputs > input:first").focus();

                        $("#validateBtn")
                            .prop("disabled", false)
                            .text("Validate");
                    }
                });
            });

        });
    </script>
