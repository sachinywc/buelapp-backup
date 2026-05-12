/**
 * reCAPTCHA V3 for Jetpack frontend script.
 *
 * Integrates Google reCAPTCHA v3 with Jetpack contact forms, comments, and WooCommerce registration
 * (including the [woocommerce_my_account] shortcode page) by generating tokens and adding nonces.
 *
 * @since 1.0
 * @updated 1.11 All console logs conditioned on debugMode.
 * @updated 1.13 Added support for WooCommerce registration form selector.
 * @updated 1.14 Expanded selector for full compatibility with the My Account page ([woocommerce_my_account]).
 * @updated 1.15 Added submit event listener for dynamic forms (prevents bots bypassing on tab-loaded register form).
 * @updated 1.16 Fixed critical submit race condition: now uses preventDefault() + programmatic submit after token is ready.
 */

// Wait for the document to fully load before executing the script.
document.addEventListener("DOMContentLoaded", function() {
    // Check if the grecaptcha object is available from Google reCAPTCHA.
    if (typeof grecaptcha === "undefined") {
        if (recaptchaforjetpackRecaptcha.debugMode === "1") {
            console.error("reCAPTCHA for Jetpack: grecaptcha not loaded. Check that the script was enqueued in recaptcha-for-jetpack.php and no ad blocker is blocking google.com.");
        }
        return;
    }

    if (recaptchaforjetpackRecaptcha.debugMode === "1") {
        console.log("reCAPTCHA for Jetpack: Document loaded and grecaptcha is available.");
    }

    // Select all forms that need reCAPTCHA protection using specific class and ID selectors.
    var forms = document.querySelectorAll(
        "form.contact-form, " +
        ".wp-block-jetpack-contact-form form, " +
        "form[id^='contact-form-'], " +
        "form.comment-form, " +
        ".jetpack-comment-form form, " +
        "form.woocommerce-form-register, " +
        ".woocommerce form.woocommerce-form-register, " +
        "form.register"
    );

    // If no forms are found, log a warning and exit.
    if (forms.length === 0) {
        if (recaptchaforjetpackRecaptcha.debugMode === "1") {
            console.warn("reCAPTCHA for Jetpack: No forms found on this page.");
        }
        return;
    }

    if (recaptchaforjetpackRecaptcha.debugMode === "1") {
        console.log("reCAPTCHA for Jetpack: Found " + forms.length + " protected form(s).");
    }

    // Process each selected form to add reCAPTCHA functionality.
    forms.forEach(function(form) {
        if (recaptchaforjetpackRecaptcha.debugMode === "1") {
            console.log("reCAPTCHA for Jetpack: Processing form — ID: " + (form.id || "no-id") + ", Classes: " + form.className);
        }

        // Ensure reCAPTCHA is ready before executing token generation.
        grecaptcha.ready(function() {
            // Define a function to generate and set the reCAPTCHA token.
            function setRecaptchaToken() {
                // Determine the action name based on form type.
                var action = (form.classList.contains('comment-form') || form.classList.contains('jetpack-comment-form')) ? "comment" : "submit";

                // Execute reCAPTCHA to get a token.
                grecaptcha.execute(recaptchaforjetpackRecaptcha.siteKey, { action: action })
                    .then(function(token) {
                        if (recaptchaforjetpackRecaptcha.debugMode === "1") {
                            console.log("reCAPTCHA for Jetpack: Token generated for form " + (form.id || "no-id") + " with classes: " + form.className);
                        }

                        // Add or update the hidden input for the token.
                        var tokenInput = form.querySelector("[name='g-recaptcha-response']");
                        if (!tokenInput) {
                            tokenInput = document.createElement("input");
                            tokenInput.type = "hidden";
                            tokenInput.name = "g-recaptcha-response";
                            form.appendChild(tokenInput);
                            if (recaptchaforjetpackRecaptcha.debugMode === "1") console.log("reCAPTCHA for Jetpack: Created new hidden token input for form with classes: " + form.className);
                        }
                        tokenInput.value = token;
                    
                    })
                    .catch(function(error) {
                        if (recaptchaforjetpackRecaptcha.debugMode === "1") console.error("reCAPTCHA for Jetpack: Token generation failed for form with classes: " + form.className, error);
                        alert('reCAPTCHA verification failed. Please try again. If this persists, check your browser’s third-party cookie settings for google.com.');
                    });
            }

            // Generate the initial token and set up interval for refresh.
            setRecaptchaToken();

            // Add a submit event listener to ensure token is present on form submission.
            // Critical fix: use dispatchEvent so Jetpack AJAX and WooCommerce validation still run.
            form.addEventListener("submit", function(event) {
                if (recaptchaforjetpackRecaptcha.debugMode === "1") {
                    console.log("reCAPTCHA for Jetpack: Form submit detected for " + (form.id || "no-id") + " with classes: " + form.className);
                }
                var tokenInput = form.querySelector("[name='g-recaptcha-response']");
                if (!tokenInput || !tokenInput.value) {
                    if (recaptchaforjetpackRecaptcha.debugMode === "1") console.warn("reCAPTCHA for Jetpack: Token missing on submit — preventing default and generating now.");
                    event.preventDefault();  // Stop immediate submission

                    grecaptcha.execute(recaptchaforjetpackRecaptcha.siteKey, { action: (form.classList.contains('comment-form') || form.classList.contains('jetpack-comment-form')) ? "comment" : "submit" })
                        .then(function(token) {
                            if (recaptchaforjetpackRecaptcha.debugMode === "1") console.log("reCAPTCHA for Jetpack: Token ready — re-dispatching submit.");
                            tokenInput = form.querySelector("[name='g-recaptcha-response']") || tokenInput;
                            if (!tokenInput) {
                                tokenInput = document.createElement("input");
                                tokenInput.type = "hidden";
                                tokenInput.name = "g-recaptcha-response";
                                form.appendChild(tokenInput);
                            }
                            tokenInput.value = token;

                            // Re-trigger submit so Jetpack AJAX / WooCommerce validation can run
                            form.dispatchEvent(new Event("submit", { cancelable: true, bubbles: true }));
                        })
                        .catch(function(error) {
                            if (recaptchaforjetpackRecaptcha.debugMode === "1") console.error("reCAPTCHA for Jetpack: Token generation failed on submit", error);
                            alert('reCAPTCHA verification failed. Please try again.');
                        });
                }
            });
        });
    });
});