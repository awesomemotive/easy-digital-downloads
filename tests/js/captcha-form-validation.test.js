// Run from the plugin root: npm run test:unit

// jQuery's ready callbacks run asynchronously; run them at once so the module initializes on import.
jest.mock(
	'jquery',
	() => {
		const jQuery = ( arg ) => {
			if ( 'function' === typeof arg ) {
				arg();
			}
			return { on: () => {} };
		};
		return { __esModule: true, default: jQuery };
	},
	{ virtual: true }
);

const FORM_HTML = `
	<form id="captcha-form">
		<input type="hidden" name="edd_action" value="user_register">
		<input type="hidden" id="edd-blocks-recaptcha" name="edd-blocks-recaptcha" value="">
		<input type="submit" name="edd_register_submit" id="submit" value="Register">
	</form>
`;

const flushPromises = () => new Promise( ( resolve ) => setTimeout( resolve, 0 ) );

const loadModule = () => {
	jest.isolateModules( () => {
		require( '../../assets/src/js/frontend/captcha/index.js' );
	} );
};

const submitForm = () => {
	const form = document.getElementById( 'captcha-form' );
	const submit = document.getElementById( 'submit' );
	const event = new Event( 'submit', { bubbles: true, cancelable: true } );
	event.submitter = submit;
	form.dispatchEvent( event );

	return event;
};

const respondWith = ( payload ) => {
	globalThis.fetch = jest.fn().mockResolvedValue( { json: () => Promise.resolve( payload ) } );
};

describe( 'CAPTCHA form validation', () => {
	let executeHandler;
	let requestSubmit;

	beforeEach( () => {
		document.body.innerHTML = FORM_HTML;

		globalThis.EDDreCAPTCHA = {
			sitekey: 'key',
			context: 'form',
			ajaxurl: '/wp-admin/admin-ajax.php',
			error: 'Error',
			error_message: 'Generic error',
		};
		executeHandler = jest.fn( ( onSuccess ) => onSuccess( 'token-123' ) );
		globalThis.EDDCaptchaHandler = { execute: executeHandler };

		requestSubmit = jest.fn();
		document.getElementById( 'captcha-form' ).requestSubmit = requestSubmit;

		jest.spyOn( console, 'error' ).mockImplementation( () => {} );
	} );

	afterEach( () => {
		jest.restoreAllMocks();
		document.body.innerHTML = '';
		delete globalThis.EDDreCAPTCHA;
		delete globalThis.EDDCaptchaHandler;
		delete globalThis.fetch;
	} );

	it( 'prevents a submit without a validated token', () => {
		respondWith( { success: true } );
		loadModule();

		expect( submitForm().defaultPrevented ).toBe( true );
	} );

	it( 'requests validation with the token on submit', async () => {
		respondWith( { success: true } );
		loadModule();

		submitForm();
		await flushPromises();

		expect( globalThis.fetch ).toHaveBeenCalledTimes( 1 );
		const [ url, options ] = globalThis.fetch.mock.calls[ 0 ];
		expect( url ).toBe( '/wp-admin/admin-ajax.php' );
		expect( options.body.get( 'action' ) ).toBe( 'edd_captcha_validate' );
		expect( options.body.get( 'token' ) ).toBe( 'token-123' );
	} );

	it( 'stores the token and resubmits with the original submitter after validation', async () => {
		respondWith( { success: true } );
		loadModule();

		submitForm();
		await flushPromises();

		expect( document.getElementById( 'edd-blocks-recaptcha' ).value ).toBe( 'token-123' );
		expect( requestSubmit ).toHaveBeenCalledWith( document.getElementById( 'submit' ) );
	} );

	it( 'does not prevent the resubmit after validation', async () => {
		respondWith( { success: true } );
		loadModule();

		submitForm();
		await flushPromises();
		const resubmit = submitForm();

		expect( resubmit.defaultPrevented ).toBe( false );
	} );

	it( 'renders the rejection message as text', async () => {
		const unsanitizedHtml = '<img src="x">';
		respondWith( { success: false, data: { error: 'invalid_captcha_bad', message: unsanitizedHtml } } );
		loadModule();

		submitForm();
		await flushPromises();

		const notice = document.getElementById( 'captcha-form' ).nextElementSibling;
		expect( notice.querySelector( 'img' ) ).toBeNull();
		expect( notice.textContent ).toContain( unsanitizedHtml );
	} );

	it( 'shows the rejection message after the form and leaves the token empty', async () => {
		respondWith( { success: false, data: { error: 'invalid_captcha_bad', message: 'Bad token' } } );
		loadModule();

		submitForm();
		await flushPromises();

		const notice = document.getElementById( 'captcha-form' ).nextElementSibling;
		expect( notice.classList.contains( 'invalid_captcha_bad' ) ).toBe( true );
		expect( notice.textContent ).toContain( 'Bad token' );
		expect( document.getElementById( 'edd-blocks-recaptcha' ).value ).toBe( '' );
		expect( requestSubmit ).not.toHaveBeenCalled();
	} );

	it( 'announces the error to screen readers', async () => {
		respondWith( { success: false, data: { error: 'invalid_captcha_bad', message: 'Bad token' } } );
		loadModule();

		submitForm();
		await flushPromises();

		const notice = document.getElementById( 'captcha-form' ).nextElementSibling;
		expect( notice.getAttribute( 'role' ) ).toBe( 'alert' );
	} );

	it( 'shows the generic error when the validation request fails', async () => {
		globalThis.fetch = jest.fn().mockRejectedValue( new Error( 'Network down' ) );
		loadModule();

		submitForm();
		await flushPromises();

		const notice = document.getElementById( 'captcha-form' ).nextElementSibling;
		expect( notice.textContent ).toContain( 'Generic error' );
		expect( document.getElementById( 'edd-blocks-recaptcha' ).value ).toBe( '' );
	} );

	it( 'shows the generic error when the provider fails', async () => {
		respondWith( { success: true } );
		executeHandler.mockImplementation( ( onSuccess, onError ) => onError( 'Provider failure' ) );
		loadModule();

		submitForm();
		await flushPromises();

		const notice = document.getElementById( 'captcha-form' ).nextElementSibling;
		expect( notice.textContent ).toContain( 'Generic error' );
		expect( globalThis.fetch ).not.toHaveBeenCalled();
	} );
} );

describe( 'CAPTCHA validation with two forms on the page', () => {
	let actionAtExecute;
	let secondRequestSubmit;

	const submitSecondForm = () => {
		const form = document.getElementById( 'lost-password-form' );
		const event = new Event( 'submit', { bubbles: true, cancelable: true } );
		event.submitter = document.getElementById( 'lost-password-submit' );
		form.dispatchEvent( event );
	};

	beforeEach( () => {
		document.body.innerHTML = `${ FORM_HTML }
			<form id="lost-password-form">
				<input type="hidden" name="edd_action" value="user_lost_password">
				<input type="hidden" id="edd-blocks-recaptcha" name="edd-blocks-recaptcha" value="">
				<input type="submit" name="edd_lost_password_submit" id="lost-password-submit" value="Get New Password">
			</form>
		`;

		globalThis.EDDreCAPTCHA = {
			sitekey: 'key',
			context: 'form',
			ajaxurl: '/wp-admin/admin-ajax.php',
			error: 'Error',
			error_message: 'Generic error',
		};
		globalThis.EDDCaptchaHandler = {
			execute: jest.fn( ( onSuccess ) => {
				actionAtExecute = globalThis.EDDreCAPTCHA.action;
				onSuccess( 'token-456' );
			} ),
		};
		globalThis.fetch = jest.fn().mockResolvedValue( { json: () => Promise.resolve( { success: true } ) } );

		document.getElementById( 'captcha-form' ).requestSubmit = jest.fn();
		secondRequestSubmit = jest.fn();
		document.getElementById( 'lost-password-form' ).requestSubmit = secondRequestSubmit;
	} );

	afterEach( () => {
		jest.restoreAllMocks();
		document.body.innerHTML = '';
		delete globalThis.EDDreCAPTCHA;
		delete globalThis.EDDCaptchaHandler;
		delete globalThis.fetch;
	} );

	it( 'resubmits the second form with its own submitter after validation', async () => {
		loadModule();

		submitSecondForm();
		await flushPromises();

		expect( secondRequestSubmit ).toHaveBeenCalledWith( document.getElementById( 'lost-password-submit' ) );
	} );

	it( 'stores the token in the second form', async () => {
		loadModule();

		submitSecondForm();
		await flushPromises();

		expect( document.querySelector( '#lost-password-form input[name="edd-blocks-recaptcha"]' ).value ).toBe( 'token-456' );
	} );

	it( 'reads the action from the submitted form', async () => {
		loadModule();

		submitSecondForm();
		await flushPromises();

		expect( actionAtExecute ).toBe( 'user_lost_password' );
	} );
} );
