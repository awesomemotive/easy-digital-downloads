/**
 * Easy Digital Downloads CAPTCHA Core
 *
 * Provider-agnostic CAPTCHA integration for checkout and form validation.
 *
 * @package EDD\Captcha
 * @since 3.6.1
 */

import $ from 'jquery';

/**
 * Executes CAPTCHA and updates the hidden input with the token.
 *
 * Delegates to the provider-specific handler defined by globalThis.EDDCaptchaHandler.
 *
 * @param {Function} onSuccess Optional callback for successful token generation.
 * @param {Function} onError   Optional callback for errors.
 */
function executeCaptcha( onSuccess, onError ) {
	if ( ! globalThis.EDDreCAPTCHA.sitekey ) {
		return;
	}

	// Check if handler is available.
	if ( typeof globalThis.EDDCaptchaHandler?.execute !== 'function' ) {
		console.error( 'CAPTCHA handler not loaded' );
		onError?.( 'Handler not loaded' );
		return;
	}

	// Delegate to the provider-specific handler.
	globalThis.EDDCaptchaHandler.execute( ( token ) => {
		onSuccess?.( token );
	}, onError );
}

/**
 * Initialize checkout-specific functionality.
 * Refreshes CAPTCHA token on a timer if the provider requires it.
 */
function initializeCheckout() {
	let tokenRefresh;

	const clearTokenRefresh = () => {
		if ( tokenRefresh ) {
			clearInterval( tokenRefresh );
			tokenRefresh = null;
		}
	};

	const startCaptcha = () => {
		clearTokenRefresh();

		// Only set up token refresh if the provider needs it.
		// (e.g., reCAPTCHA v3 tokens expire after 2 minutes)
		if ( globalThis.EDDCaptchaHandler?.needsRefresh ) {
			tokenRefresh = setInterval( () => {
				executeCaptcha( null, () => {
					// On checkout, show critical error if CAPTCHA fails.
					const form = document.getElementById( 'edd_purchase_form' );
					if ( form ) {
						form.innerHTML = `<div class="edd_errors edd-alert edd-alert-error">${ globalThis.EDDreCAPTCHA.checkoutFailure }</div>`;
					}
				} );
			}, 1000 * 110 ); // Refresh every 110 seconds (before 2-minute expiry).
		}

		executeCaptcha();
	};

	// These events are triggered through jQuery, so native listeners never see them.
	// Start token refresh when gateway loads.
	$( document.body ).on( 'edd_gateway_loaded', startCaptcha );

	// With AJAX disabled, edd-ajax never loads, so the gateway event never fires.
	if ( globalThis.EDDreCAPTCHA.ajaxDisabled ) {
		$( startCaptcha );
	}

	// Clear interval on form submission.
	$( document.body ).on( 'submit', '#edd_purchase_form', clearTokenRefresh );

	// Clear interval when checkout is unloaded.
	$( document.body ).on( 'edd_checkout_unloaded', clearTokenRefresh );
}

/**
 * Initialize form validation-specific functionality.
 * Validates the CAPTCHA token before each form with a CAPTCHA input submits.
 */
function initializeFormValidation() {
	const forms = new Set();
	document.querySelectorAll( 'input[name="edd-blocks-recaptcha"]' ).forEach( ( captchaInput ) => {
		const form = captchaInput.form;
		if ( form && ! forms.has( form ) ) {
			forms.add( form );
			bindFormValidation( form, captchaInput );
		}
	} );
}

/**
 * Validates the CAPTCHA token before one form submits.
 *
 * @param {HTMLFormElement}  form         The form.
 * @param {HTMLInputElement} captchaInput The form's CAPTCHA token input.
 */
function bindFormValidation( form, captchaInput ) {
	let isProcessing = false;
	let validated = false;

	/**
	 * Remove existing CAPTCHA error messages.
	 */
	const removeExistingErrors = () => {
		document.querySelectorAll( '.edd_errors.invalid_captcha_bad, .edd_errors.invalid_captcha' ).forEach( ( error ) => {
			error.remove();
		} );
	};

	/**
	 * Show a CAPTCHA error after the form.
	 *
	 * @param {string} type    Class naming the error.
	 * @param {string} message Error message.
	 */
	const showError = ( type, message ) => {
		removeExistingErrors();
		const errorNode = document.createElement( 'div' );
		errorNode.classList.add( 'edd_errors', 'edd-alert', 'edd-alert-error', 'invalid_captcha', type );
		errorNode.setAttribute( 'role', 'alert' );
		const paragraph = document.createElement( 'p' );
		paragraph.className = 'edd_error';
		const label = document.createElement( 'strong' );
		label.textContent = globalThis.EDDreCAPTCHA.error;
		paragraph.append( label, `: ${ message }` );
		errorNode.append( paragraph );
		form.after( errorNode );
	};

	form.addEventListener( 'submit', ( event ) => {
		// The token is validated, so let the resubmit through.
		if ( validated ) {
			validated = false;
			return;
		}

		event.preventDefault();

		// Prevent multiple simultaneous executions.
		if ( isProcessing ) {
			return;
		}

		// requestSubmit() needs the submitter, since handlers read the submit button's name.
		const submitter = event.submitter;
		isProcessing = true;
		removeExistingErrors();

		// The reCAPTCHA handler reads the action from here.
		const actionInput = form.querySelector( 'input[name="edd_action"]' );
		if ( actionInput ) {
			globalThis.EDDreCAPTCHA.action = actionInput.value;
		}

		executeCaptcha(
			async ( token ) => {
				try {
					const response = await fetch( globalThis.EDDreCAPTCHA.ajaxurl, {
						method: 'POST',
						credentials: 'same-origin',
						body: new URLSearchParams( {
							action: 'edd_captcha_validate',
							token,
						} ),
					} );
					const result = await response.json();
					isProcessing = false;

					if ( result.success ) {
						captchaInput.value = token;
						validated = true;
						if ( submitter ) {
							form.requestSubmit( submitter );
						} else {
							form.requestSubmit();
						}
						return;
					}

					captchaInput.value = '';
					validated = false;
					showError( result.data.error, result.data.message );
				} catch ( error ) {
					isProcessing = false;
					captchaInput.value = '';
					validated = false;
					console.error( 'CAPTCHA AJAX error:', error );
					showError( 'invalid_captcha_bad', globalThis.EDDreCAPTCHA.error_message );
				}
			},
			() => {
				isProcessing = false;
				captchaInput.value = '';
				validated = false;
				showError( 'invalid_captcha_bad', globalThis.EDDreCAPTCHA.error_message );
			}
		);
	} );
}

// Initialize based on context.
if ( globalThis.EDDreCAPTCHA.context === 'checkout' ) {
	initializeCheckout();
} else {
	$( initializeFormValidation );
}
