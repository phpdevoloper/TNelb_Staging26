/**
 * TNELB — Applicant registration wizard (3 steps: mobile OTP → details → done).
 *
 * Plain ES2020+, no jQuery. Loaded with `defer`, so the DOM is ready by the
 * time this runs. All DOM hooks are `data-*` attributes published by
 * resources/views/register.blade.php; endpoints come from the
 * `[data-wizard]` element (this file is a static asset — never Blade-compiled,
 * so it must not contain `{{ ... }}` placeholders).
 */
(() => {
    "use strict";

    /**
     * Parse DD-MM-YYYY (also DD/MM/YYYY and YYYY-MM-DD) into a local Date.
     * Returns null for empty or impossible dates (e.g. 31-02-2000).
     */
    const parseDob = (value) => {
        const text = String(value ?? "").trim();

        let y, m, d;
        let match = text.match(/^(\d{1,2})[-/](\d{1,2})[-/](\d{4})$/);
<<<<<<< HEAD

        if (match) {
            [d, m, y] = [+match[1], +match[2], +match[3]];

=======
        if (match) {
            [d, m, y] = [+match[1], +match[2], +match[3]];
>>>>>>> 9cd1a0d3965bd1e40ebddcfe9359ed6eb5a67726
        } else if ((match = text.match(/^(\d{4})-(\d{2})-(\d{2})$/))) {
            [y, m, d] = [+match[1], +match[2], +match[3]];

        } else {
            return null;
        }

        const date = new Date(y, m - 1, d);

        return date.getFullYear() === y &&
            date.getMonth() === m - 1 &&
            date.getDate() === d
            ? date
            : null;
    };

    /** Client-side rules, evaluated against the FormData snapshot of step 2. */
    const VALIDATORS = [
        {
            field: "first_name",
            message: "First name is required.",
            test: ({ first_name: value = "" }) => value.trim().length > 0,
        },
        {
            field: "last_name",
            message: "Last name is required.",
            test: ({ last_name: value = "" }) => value.trim().length > 0,
        },
        {
            field: "date_of_birth",
            message: "Enter a valid Date of Birth in DD-MM-YYYY format.",
            test: ({ date_of_birth: value = "" }) => parseDob(value) !== null,
        },
        {
            field: "date_of_birth",
            message: "Year of birth cannot be earlier than 1935.",
            // Empty/invalid values are reported by the format rule above.
            test: ({ date_of_birth: value = "" }) => {
                const dob = parseDob(value);
                return dob === null || dob.getFullYear() >= 1935;
            },
        },
        {
            field: "date_of_birth",
            message: "You must be at least 18 years old to register.",
            test: ({ date_of_birth: value = "" }) => {
                const dob = parseDob(value);
                if (dob === null) return true; // reported by the format rule
                const today = new Date();
                if (dob >= today) return false;
                const age = today.getFullYear() - dob.getFullYear();
                const monthDiff = today.getMonth() - dob.getMonth();
                const actualAge = monthDiff < 0 || (monthDiff === 0 && today.getDate() < dob.getDate()) ? age - 1 : age;
                return actualAge >= 18;
            },
        },
        {
            field: "gender",
            message: "Please select gender.",
            test: ({ gender = "" }) => gender.trim().length > 0,
        },
        {
            field: "email",
            message: "Enter a valid email address.",
            test: ({ email = "" }) =>
                /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email.trim()),
        },
        {
            field: "address_line1",
            message: "Address line 1 is required.",
            test: ({ address_line1: value = "" }) => value.trim().length > 0,
        },
        // address_line2 is optional: it may be submitted empty, so it has no validator.
        // The input's maxlength caps its length on the client; the server re-checks it.
        {
            field: "city",
            message: "Village / town / city is required.",
            test: ({ city = "" }) => city.trim().length > 0,
        },
        {
            field: "state",
            message: "Please select a state.",
            test: ({ state = "" }) => state.trim().length > 0,
        },
        {
            // The district dropdown only exists for Tamil Nadu (see toggleDistrict), so it is
            // required exactly when it is on screen.
            field: "district",
            message: "Please select a district.",
            test: ({ state = "", district = "" }) =>
                state !== "Tamil Nadu" || district.trim().length > 0,
        },
        {
            field: "pincode",
            message: "Enter a valid 6-digit pin code.",
            test: ({ pincode = "" }) => /^\d{6}$/.test(pincode.trim()),
        },
    ];

    const INPUT_FILTERS = {
        digits: /[^0-9]/g,
        letters: /[^A-Za-z\s]/g,
    };

    const MOBILE_PATTERN = /^[6-9]\d{9}$/;

    const RegisterWizard = {
        step: 1,
        otpVerified: false,
        timerId: null,
        otpBlockTimerId: null,
        otpBlockedUntil: null,
        resizeFrame: null,
        otpBlockExpired: false,
        root: null,
        urls: {},
        csrf: "",
        els: {},

        /* ------------------------------------------------------------------ */
        /* Bootstrap                                                           */
        /* ------------------------------------------------------------------ */

        /** DD-MM-YYYY date picker for Date of Birth (1935 .. 18 years ago). */
        initDobPicker() {
            const input = document.getElementById("date_of_birth");
            if (!input || typeof window.flatpickr !== "function") return;
            const latest = new Date();
            latest.setFullYear(latest.getFullYear() - 18);
            window.flatpickr(input, {
                dateFormat: "d-m-Y",
                allowInput: true,
                minDate: new Date(1935, 0, 1),
                maxDate: latest,
            });
        },

        init() {
            this.root = document.querySelector("[data-wizard]");
            if (!this.root) return;

<<<<<<< HEAD
            const { otpUrl = "", storeUrl = "", verifyUrl = "" } = this.root.dataset;
            this.urls = { otp: otpUrl, store: storeUrl, verify: verifyUrl };
=======
            const { otpUrl = "", verifyUrl = "", storeUrl = "" } =
                this.root.dataset;
            this.urls = { otp: otpUrl, verify: verifyUrl, store: storeUrl };
>>>>>>> 9cd1a0d3965bd1e40ebddcfe9359ed6eb5a67726
            this.csrf =
                document.querySelector('meta[name="csrf-token"]')?.content ??
                "";

            if (!this.urls.otp || !this.urls.verify || !this.urls.store) {
                console.error(
                    "[register] Missing data-otp-url / data-verify-url / data-store-url on [data-wizard].",
                );
            }
            if (!this.csrf) {
                console.error(
                    '[register] Missing <meta name="csrf-token">; POST requests will be rejected.',
                );
            }

            this.cacheElements();
            this.initDobPicker();
            this.bindEvents();
            this.goToStep(1, { focus: false });
        },

        cacheElements() {
            const find = (selector) => this.root.querySelector(selector);
            const findAll = (selector) => [
                ...this.root.querySelectorAll(selector),
            ];

            this.els = {
                card: document.querySelector(
                    ".register-form > .auto-container",
                ),
                panels: findAll("[data-panel]"),
                steps: findAll("[data-wiz-step]"),
                lines: findAll("[data-wiz-line]"),
                phone: find("[data-phone-input]"),
                sendBtn: find("[data-send-otp]"),
                otpSection: find("[data-otp-section]"),
                otpDigits: findAll("[data-otp-digit]"),
                otpTimer: find("[data-otp-timer]"),
                otpTimerWrap: find("[data-otp-timer-wrap]"),
                // otpResend: find("[startOtpBlockTimer]"),
                otpResend: find("[data-otp-resend]"),
                otpNext: find('[data-action="verify-otp"]'),
                form: find("[data-register-form]"),
                mobileMirror: find("[data-mobile-mirror]"),
                stateSelect: find("[data-state-select]"),
                districtRow: find("[data-district-row]"),
                districtSelect: find("[data-district-select]"),
                submitBtn: find('[data-register-form] [type="submit"]'),
                formAlert: find("[data-form-alert]"),
                formAlertText: find("[data-form-alert-text]"),
                success: {
                    name: find('[data-success="name"]'),
                    mobile: find('[data-success="mobile"]'),
                    email: find('[data-success="email"]'),
                },
            };
        },

        /** One listener per event type on the wizard root — works for markup added later too. */
        bindEvents() {
            this.root.addEventListener("click", (event) => this.onClick(event));
            this.root.addEventListener("input", (event) => this.onInput(event));
            this.root.addEventListener("keydown", (event) =>
                this.onKeyDown(event),
            );
            this.root.addEventListener("paste", (event) => this.onPaste(event));
            this.root.addEventListener("change", (event) =>
                this.onChange(event),
            );

            this.els.form?.addEventListener("submit", (event) =>
                this.onSubmit(event),
            );
        },

        /* ------------------------------------------------------------------ */
        /* Delegated events                                                    */
        /* ------------------------------------------------------------------ */

        onClick(event) {
            const trigger = event.target.closest("[data-action]");
            if (!trigger) return;

            const { action, step } = trigger.dataset;

            switch (action) {
                case "send-otp":
                    this.sendOtp();
                    break;
                case "verify-otp":
                    this.verifyOtp();
                    break;
                case "go-to-step":
                    this.goToStep(Number(step));
                    break;
                default:
                    console.error(
                        `[register] Unhandled data-action="${action}".`,
                    );
            }
        },

        onInput(event) {
            const field = event.target;

            if (field.matches("[data-otp-digit]")) {
                this.onOtpDigitInput(field);
                return;
            }

            this.applyFilter(field);

            if (field.matches("[data-phone-input]")) {
                this.otpVerified = false;
                this.setNextEnabled(false);
                this.clearError("mobile");
                return;
            }

            if (field.name) this.clearError(field.name);
            this.hideFormAlert();
        },

        onKeyDown(event) {
            const field = event.target;

            if (field.matches("[data-phone-input]") && event.key === "Enter") {
                event.preventDefault();
                this.sendOtp();
                return;
            }

            if (!field.matches("[data-otp-digit]")) return;

            if (event.key === "Backspace" && field.value === "") {
                event.preventDefault();
                this.focusSibling(field, -1);
            } else if (event.key === "ArrowLeft") {
                this.focusSibling(field, -1);
            } else if (event.key === "ArrowRight") {
                this.focusSibling(field, 1);
            }
        },

        onPaste(event) {
            if (!event.target.matches("[data-otp-digit]")) return;

            const pasted = (event.clipboardData?.getData("text") ?? "").replace(
                /\D/g,
                "",
            );
            if (!pasted) return;

            event.preventDefault();

            const { otpDigits } = this.els;
            const start = otpDigits.indexOf(event.target);

            [...pasted]
                .slice(0, otpDigits.length - start)
                .forEach((digit, offset) => {
                    otpDigits[start + offset].value = digit;
                });

            const filled = Math.min(
                start + pasted.length,
                otpDigits.length - 1,
            );
            otpDigits[filled].focus();
            this.setNextEnabled(this.otpValue().length === otpDigits.length);
        },

        onChange(event) {
            if (event.target.matches("[data-state-select]")) {
                this.toggleDistrict(event.target.value === "Tamil Nadu");
            }
        },

        /* ------------------------------------------------------------------ */
        /* Step 1 — mobile + OTP                                               */
        /* ------------------------------------------------------------------ */

hideOtpSection() {
    const { otpSection, otpResend, otpTimerWrap } = this.els;

    if (otpSection) {
        otpSection.style.display = "none";
        otpSection.classList.remove("is-visible");
        otpSection.setAttribute("aria-hidden", "true");
    }

    otpResend?.setAttribute("hidden", "");
    otpTimerWrap?.setAttribute("hidden", "");

    this.els.otpDigits.forEach(input => {
        input.value = "";
        input.disabled = true;
    });
},


startOtpBlockTimer(blockedUntil) {

    const { sendBtn, otpSection, otpResend, otpTimer, otpTimerWrap } = this.els;

    // Parse the server's blocked_until timestamp.
    // Laravel format: 2026-11-26 14:44:11
    const normalizedDate = blockedUntil.includes("T")
        ? blockedUntil
        : blockedUntil.replace(" ", "T");

    const blockedTime = new Date(normalizedDate).getTime();

    if (!Number.isFinite(blockedTime)) {
        console.error("Invalid blocked_until:", blockedUntil);
        return;
    }

    this.otpBlockedUntil = blockedTime;
    this.otpBlockExpired = false;

    if (this.otpBlockTimerId) {
        clearInterval(this.otpBlockTimerId);
        this.otpBlockTimerId = null;
    }

    // Hide OTP section.
    this.hideOtpSection();

    // Hide Resend OTP.
    if (otpResend) {
        otpResend.hidden = true;
        otpResend.disabled = true;
    }

    // Show countdown.
    otpTimerWrap?.removeAttribute("hidden");

    // Disable Send OTP.
    if (sendBtn) {
        sendBtn.disabled = true;
    }

    const updateTimer = () => {

        const remaining = Math.max(
            0,
            Math.ceil((this.otpBlockedUntil - Date.now()) / 1000)
        );

        if (remaining <= 0) {
            clearInterval(this.otpBlockTimerId);
            this.otpBlockTimerId = null;
            this.otpBlockedUntil = null;

            if (otpTimer) {
                otpTimer.textContent = "Block expired. Refreshing page...";
            }

            // Automatically refresh after the block period expires.
            setTimeout(() => {
                window.location.reload();
            }, 1000);

            return;
        }
        const minutes = Math.floor(remaining / 60);
        const seconds = remaining % 60;

        const formattedTime =
            `${String(minutes).padStart(2, "0")}:${String(seconds).padStart(2, "0")}`;

        if (otpTimer) {
            otpTimer.textContent = `Try again after ${formattedTime}`;
        }

        this.showErrors([{
            field: "mobile",
            message: `You have entered an incorrect OTP 3 times. OTP verification is blocked for ${formattedTime}.`
        }]);
    };

    // Run immediately, then every second.
    updateTimer();

    if (this.otpBlockedUntil) {
        this.otpBlockTimerId = setInterval(updateTimer, 1000);
    }
},

async sendOtp() {
    const { phone, sendBtn } = this.els;
    const mobile = phone.value.trim();

    // Prevent requests during an active block.
    if (
        this.otpBlockedUntil &&
        Date.now() < this.otpBlockedUntil
    ) {
        return;
    }

    this.clearError("mobile");
    this.clearError("otp");
    this.otpVerified = false;
    this.setNextEnabled(false);

    // Validate mobile number.
    if (!MOBILE_PATTERN.test(mobile)) {
        this.showErrors([
            {
                field: "mobile",
                message:
                    "Enter a valid 10-digit mobile number starting with 6-9.",
            },
        ]);

        phone.focus();
        return;
    }

    const body = new FormData();
    body.append("mobile", mobile);

    this.setBusy(
        sendBtn,
        true,
        '<i class="fa fa-spinner fa-spin" aria-hidden="true"></i> Sending OTP…'
    );

    try {
        const { ok, status, payload } = await this.post(
            this.urls.otp,
            body
        );

        // Handle blocked mobile first.
        if (payload?.blocked_until) {
            this.startOtpBlockTimer(payload.blocked_until);
            return;
        }

        // Handle OTP generation errors.
        if (!ok || payload.success !== true) {

            // Laravel validation errors.
            if (status === 422 && payload.errors) {
                Object.entries(payload.errors).forEach(
                    ([field, messages]) => {
                        this.showErrors([
                            {
                                field: field,
                                message: messages[0],
                            },
                        ]);
                    }
                );

                return;
            }

            const message =
                payload.errors?.mobile?.[0] ??
                payload.message ??
                "Unable to send OTP.";

            this.showErrors([
                {
                    field: "mobile",
                    message: message,
                },
            ]);

            console.error(
                `[register] generate-otp failed: ${message}`
            );

            return;
        }

        // OTP successfully generated.
        this.otpBlockedUntil = null;

        if (this.otpBlockTimerId) {
            clearInterval(this.otpBlockTimerId);
            this.otpBlockTimerId = null;
        }

        // Custom OTP toast notification.
        if (payload.otp) {

            let toastContainer = document.getElementById(
                "otp-toast-container"
            );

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

            // Remove previous toast.
            toastContainer.innerHTML = "";

            const toast = document.createElement("div");

            toast.style.cssText = `
                background: #198754;
                color: #fff;
                padding: 16px;
                border-radius: 8px;
                box-shadow: 0 4px 15px rgba(0,0,0,0.2);
                font-size: 14px;
                line-height: 1.6;
                position: relative;
            `;

            const message = document.createElement("div");

            message.textContent =
                payload.toast || "OTP generated successfully.";

            const otpText = document.createElement("div");

            otpText.style.cssText = `
                font-size: 22px;
                font-weight: bold;
                letter-spacing: 5px;
                margin-top: 10px;
            `;

            otpText.textContent = "OTP: " + payload.otp;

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

            closeBtn.addEventListener("click", () => toast.remove());

            toast.appendChild(closeBtn);
            toast.appendChild(message);
            toast.appendChild(otpText);

            toastContainer.appendChild(toast);

            // Automatically disappear after 30 seconds.
            setTimeout(() => {
                toast.remove();
            }, 30000);
        }

        // Reveal OTP section only after successful OTP generation.
        this.revealOtpSection();
        this.resetOtpDigits();

        this.startOtpTimer(
            Number(this.els.otpSection?.dataset.otpSeconds) || 30
        );

        // Refresh page only when the previous block has expired.
        if (
            this.otpBlockedUntil === null &&
            this.otpBlockExpired === true
        ) {
            window.location.reload();
        }

    } catch (error) {

        console.error(
            "[register] generate-otp request error:",
            error
        );

        this.showErrors([
            {
                field: "mobile",
                message:
                    "Network problem — check your connection and try again.",
            },
        ]);

    } finally {

        this.setBusy(sendBtn, false);

        // Keep button disabled if mobile is still blocked.
        if (
            this.otpBlockedUntil &&
            Date.now() < this.otpBlockedUntil
        ) {
            sendBtn.disabled = true;
        }
    }
},


        async verifyOtp() {

                const { phone } = this.els;

                const mobile = phone.value.trim();

                const otpInputs = document.querySelectorAll(".otp-digit");

                const enteredOtp = Array.from(otpInputs)
                    .map(input => input.value.trim())
                    .join("");

                this.clearError("otp");

                if (enteredOtp.length !== 6 || !/^\d{6}$/.test(enteredOtp)) {

                    this.showErrors([{
                        field: "otp",
                        message: "Please enter a valid 6-digit OTP."
                    }]);

                    return;
                }

                const body = new FormData();

                body.append("mobile", mobile);
                body.append("otp", enteredOtp);

                try {

                    const { ok, payload } = await this.post(this.urls.verify, body);

                    if (!ok || payload.success !== true) {
                        const otpError = document.getElementById("otp-error");

                        if (otpError) {
                            otpError.textContent =
                                payload.message || "Incorrect OTP. Please try again.";
                            otpError.style.display = "block";
                        }

                        this.otpVerified = false;
                        this.setNextEnabled(false);
                        return;
                    }

                    // OTP successfully verified
                    this.otpVerified = true;
                    this.setNextEnabled(true);

                    // Copy verified mobile number into Step 2 hidden input
                    const mobile = this.els.phoneInput?.value.trim();

                    const mobileMirror = document.querySelector("[data-mobile-mirror]");

                    if (mobileMirror) {
                        mobileMirror.value = mobile;
                    }

                    // Clear OTP error
                    const otpError = document.getElementById("otp-error");

                    if (otpError) {
                        otpError.textContent = "";
                        otpError.style.display = "none";
                    }

                    // Move to Registration Form
                    this.goToStep(2);

                } catch (error) {

                    this.showErrors([{
                        field: "otp",
                        message: "Unable to verify OTP. Please try again."
                    }]);

                    console.error("OTP verification error:", error);
                }
            },

            goToStep(step) {
                // Switch panels
                document.querySelectorAll("[data-panel]").forEach(panel => {
                    const panelStep = Number(panel.dataset.panel);

                    panel.classList.toggle("is-active", panelStep === step);
                    panel.setAttribute(
                        "aria-hidden",
                        panelStep === step ? "false" : "true"
                    );
                });

                // Update stepper
                document.querySelectorAll("[data-wiz-step]").forEach(stepElement => {
                    const stepNumber = Number(stepElement.dataset.wizStep);

                    stepElement.classList.toggle(
                        "is-active",
                        stepNumber === step
                    );

                    stepElement.classList.toggle(
                        "is-complete",
                        stepNumber < step
                    );
                });

                // Update progress lines
                document.querySelectorAll("[data-wiz-line]").forEach(line => {
                    const lineNumber = Number(line.dataset.wizLine);

                    line.classList.toggle(
                        "is-complete",
                        lineNumber < step
                    );
                });

                // Scroll to the active panel
                const activePanel = document.querySelector(
                    `[data-panel="${step}"]`
                );

                activePanel?.focus();

                activePanel?.scrollIntoView({
                    behavior: "smooth",
                    block: "start"
                });
            },

        revealOtpSection() {
            const { otpSection, otpDigits } = this.els;
            if (!otpSection) return;

            otpSection.style.display = "block";
            void otpSection.offsetHeight; // force reflow so the CSS fade-in runs
            otpSection.classList.add("is-visible");
            otpSection.setAttribute("aria-hidden", "false");

            otpDigits.forEach((digit) => {
                digit.disabled = false;
            });
        },

        resetOtpDigits() {
            this.els.otpDigits.forEach((digit) => {
                digit.value = "";
            });
            this.els.otpDigits[0]?.focus();
        },

        otpValue() {
            return this.els.otpDigits.map(({ value }) => value).join("");
        },

        onOtpDigitInput(input) {
            input.value = input.value.replace(/\D/g, "").slice(0, 1);
            if (input.value) this.focusSibling(input, 1);

            this.clearError("otp");
            this.setNextEnabled(
                this.otpValue().length === this.els.otpDigits.length,
            );
        },

        focusSibling(input, direction) {
            const { otpDigits } = this.els;
            const next = otpDigits[otpDigits.indexOf(input) + direction];
            next?.focus();
            next?.select?.();
        },

        setNextEnabled(enabled) {
            if (this.els.otpNext) this.els.otpNext.disabled = !enabled;
        },

        startOtpTimer(seconds) {
            const { otpTimer, otpTimerWrap, otpResend } = this.els;
            let remaining = seconds;

            window.clearInterval(this.timerId);
            otpTimerWrap?.removeAttribute("hidden");
            otpResend?.setAttribute("hidden", "");

            const tick = () => {
                const minutes = String(Math.floor(remaining / 60)).padStart(
                    2,
                    "0",
                );
                const secs = String(remaining % 60).padStart(2, "0");
                if (otpTimer) otpTimer.textContent = `${minutes}:${secs}`;

                if (remaining <= 0) {
                    window.clearInterval(this.timerId);
                    otpTimerWrap?.setAttribute("hidden", "");
                    otpResend?.removeAttribute("hidden");
                    return;
                }

                remaining -= 1;
            };

            tick();
            this.timerId = window.setInterval(tick, 1000);
        },

        /* ------------------------------------------------------------------ */
        /* Step 2 — registration details                                       */
        /* ------------------------------------------------------------------ */

        toggleDistrict(show) {
            const { districtRow, districtSelect } = this.els;
            if (!districtRow || !districtSelect) return;

            if (show) {
                districtRow.removeAttribute("hidden");
                districtSelect.disabled = false;
            } else {
                districtRow.setAttribute("hidden", "");
                districtSelect.disabled = true;
                districtSelect.value = "";
                this.clearError("district");
            }
        },

        async onSubmit(event) {
            event.preventDefault();

            const { form, phone, mobileMirror, submitBtn } = this.els;

            this.clearErrors();
            if (mobileMirror && phone) mobileMirror.value = phone.value.trim();

            const data = Object.fromEntries(new FormData(form).entries());
            const failures = VALIDATORS.filter(({ test }) => !test(data)).map(
                ({ field, message }) => ({ field, message }),
            );

            if (failures.length > 0) {
                this.showErrors(failures);
                this.focusField(failures[0].field);
                return;
            }

            this.setBusy(
                submitBtn,
                true,
                '<i class="fa fa-spinner fa-spin" aria-hidden="true"></i> Saving…',
            );

            try {
              const { ok, payload } = await this.post(
                    this.urls.store,
                    new FormData(form)
                );

                console.log("API Status:", ok);
                console.log("API Response:", payload);

              if (ok && payload.success === true) {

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
                            padding: 16px;
                            border-radius: 8px;
                            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
                            font-size: 14px;
                            line-height: 1.6;
                            position: relative;
                        `;

                        const message = document.createElement("div");

                        message.textContent = (payload.temp_msg || payload.message)
                            .replace("{#var#}", payload.mobile || "");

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

                        closeBtn.addEventListener("click", () => toast.remove());

                        toast.appendChild(closeBtn);
                        toast.appendChild(message);

                        toastContainer.appendChild(toast);

                        setTimeout(() => {
                            toast.remove();
                        }, 30000);

                          this.fillSuccessCard(data);
                            this.goToStep(3);

                            return;
                        
                    }

              // Handle registration failure
            this.showFormAlert(
                payload.message || "Registration failed."
            );

            const serverErrors = Object.entries(payload.errors ?? {}).map(
                ([field, messages]) => ({
                    field,
                    message: messages?.[0] ?? "Invalid value.",
                }),
            );

            if (serverErrors.length > 0) {

                this.showErrors(serverErrors);
                this.focusField(serverErrors[0].field);

            } else {

                this.showFormAlert(
                    payload.message || "Registration could not be saved. Please try again."
                );
            }

                console.error(
                    "[register] register.store rejected the submission:",
                    payload,
                );
            } catch (error) {
                this.showFormAlert(
                    "Network problem — check your connection and try again.",
                );
                console.error(
                    "[register] register.store request error:",
                    error,
                );
            } finally {
                this.setBusy(submitBtn, false);
            }
        },

        fillSuccessCard(data) {
            const {
                salutation = "",
                first_name: firstName = "",
                last_name: lastName = "",
                mobile = "",
                email = "",
            } = data;

            const { name, mobile: mobileEl, email: emailEl } = this.els.success;

            if (name)
                name.textContent = [salutation, firstName, lastName]
                    .filter(Boolean)
                    .join(" ");
            if (mobileEl) mobileEl.textContent = mobile ? `+91 ${mobile}` : "-";
            if (emailEl) emailEl.textContent = email || "-";
        },

        /* ------------------------------------------------------------------ */
        /* Errors                                                              */
        /* ------------------------------------------------------------------ */

        showErrors(errors) {
            errors.forEach(({ field, message }) => {
                const slot = this.root.querySelector(`[data-error="${field}"]`);

                if (slot) {
                    slot.textContent = message;
                } else {
                    this.showFormAlert(message);
                    console.error(
                        `[register] No [data-error="${field}"] placeholder for: ${message}`,
                    );
                }

                this.root
                    .querySelectorAll(`[name="${field}"]`)
                    .forEach((control) =>
                        control.setAttribute("aria-invalid", "true"),
                    );
            });

            // A rejected mobile number belongs to step 1 — send the user back there.
            if (
                errors.some(({ field }) => field === "mobile") &&
                this.step !== 1
            ) {
                this.goToStep(1);
            }
        },

        clearError(field) {
            const slot = this.root.querySelector(`[data-error="${field}"]`);
            if (slot) slot.textContent = "";

            this.root
                .querySelectorAll(`[name="${field}"]`)
                .forEach((control) => control.removeAttribute("aria-invalid"));
        },

        clearErrors() {
            this.root.querySelectorAll("[data-error]").forEach((slot) => {
                slot.textContent = "";
            });
            this.root.querySelectorAll("[aria-invalid]").forEach((control) => {
                control.removeAttribute("aria-invalid");
            });
            this.hideFormAlert();
        },

        showFormAlert(message) {
            const { formAlert, formAlertText } = this.els;
            if (!formAlert || !formAlertText) return;

            formAlertText.textContent = message;
            formAlert.removeAttribute("hidden");
        },

        hideFormAlert() {
            this.els.formAlert?.setAttribute("hidden", "");
        },

        focusField(field) {
            const control = this.root.querySelector(
                `[name="${field}"]:not([disabled])`,
            );
            control?.focus();
        },

        /* ------------------------------------------------------------------ */
        /* Wizard chrome                                                       */
        /* ------------------------------------------------------------------ */

        goToStep(step, { focus = true } = {}) {
            if (!Number.isInteger(step) || step < 1) {
                console.error(`[register] Ignoring invalid step: ${step}`);
                return;
            }

            this.step = step;

            this.els.panels.forEach((panel) => {
                const isActive = Number(panel.dataset.panel) === step;
                panel.classList.toggle("is-active", isActive);
                panel.inert = !isActive; // locked panels stay laid out but unfocusable
            });

            this.els.steps.forEach((marker) => {
                const index = Number(marker.dataset.wizStep);
                const bullet = marker.querySelector("span");

                marker.classList.toggle("is-active", index === step);
                marker.classList.toggle("is-done", index < step);

                if (index === step) {
                    marker.setAttribute("aria-current", "step");
                } else {
                    marker.removeAttribute("aria-current");
                }

                if (bullet) {
                    bullet.innerHTML =
                        index < step
                            ? '<i class="fa fa-check" aria-hidden="true"></i>'
                            : String(index);
                }
            });

            const [line1, line2] = this.els.lines;
            if (line1) line1.style.width = step > 1 ? "100%" : "60%";
            if (line2)
                line2.style.width =
                    step > 2 ? "100%" : step === 2 ? "60%" : "0";

            if (focus) {
                this.els.panels
                    .find((panel) => Number(panel.dataset.panel) === step)
                    ?.focus({ preventScroll: true });
            }
        },

        /* ------------------------------------------------------------------ */
        /* Helpers                                                             */
        /* ------------------------------------------------------------------ */

        /**
         * POST a FormData payload and always resolve to a predictable shape.
         * @returns {Promise<{ok: boolean, status: number, payload: Object}>}
         */
        async post(url, formData) {
    try {
        const response = await fetch(url, {
            method: "POST",
            body: formData,
            headers: {
                "X-CSRF-TOKEN": document.querySelector(
                    'meta[name="csrf-token"]'
                )?.content,
                "Accept": "application/json"
            }
        });

        const payload = await response.json();

        return {
            ok: response.ok,
            status: response.status,
            payload: payload
        };

    } catch (error) {
        console.error("Fetch Error:", error);

        return {
            ok: false,
            status: 0,
            payload: {
                success: false,
                message: "Network problem — check your connection and try again."
            }
        };
    }
},

        applyFilter(input) {
            const pattern = INPUT_FILTERS[input.dataset.filter];
            if (!pattern) return;

            const limit =
                input.maxLength > 0 ? input.maxLength : input.value.length;
            const cleaned = input.value.replace(pattern, "").slice(0, limit);
            if (cleaned === input.value) return;

            const caret = input.selectionStart;
            input.value = cleaned;

            if (input.type === "text" || input.type === "tel") {
                const position = Math.min(
                    caret ?? cleaned.length,
                    cleaned.length,
                );
                input.setSelectionRange(position, position);
            }
        },

        setBusy(button, busy, busyLabel = "") {
            if (!button) return;

            if (busy) {
                button.dataset.idleLabel ??= button.innerHTML;
                if (busyLabel) button.innerHTML = busyLabel;
                button.disabled = true;
                button.setAttribute("aria-busy", "true");
                return;
            }

            if (button.dataset.idleLabel)
                button.innerHTML = button.dataset.idleLabel;
            button.disabled = false;
            button.removeAttribute("aria-busy");
        },
    };

    // The <script> tag is deferred, so the DOM is already parsed here; the guard
    // keeps the file safe if it is ever loaded without `defer`.
    if (document.readyState === "loading") {
        document.addEventListener(
            "DOMContentLoaded",
            () => RegisterWizard.init(),
            { once: true },
        );
    } else {
        RegisterWizard.init();
    }
})();
