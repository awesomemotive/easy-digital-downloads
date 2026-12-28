// Run from the plugin root: npm run test:unit

jest.mock(
	'utils',
	() => ( {
		apiRequest: jest.fn(),
		generateNotice: jest.fn( () => '<div class="edd-stripe-alert"></div>' ),
		consoleOutput: jest.fn(),
	} ),
	{ virtual: true }
);
jest.mock(
	'@easy-digital-downloads/cart-loading',
	() => {
		let sequence = 0;
		return {
			beginLoading: jest.fn( ( source ) => `${ source }-${ ++sequence }` ),
			endLoading: jest.fn(),
		};
	},
	{ virtual: true }
);
jest.mock( '../../assets/src/js/frontend/gateways/stripe/payment-elements/index.js', () => ( {
	createAndMountElement: jest.fn(),
	getBillingDetails: jest.fn( () => ( {} ) ),
} ) );

const PURCHASE_LOADING_TIMEOUT = 120000;

const flush = () => new Promise( ( resolve ) => setTimeout( resolve, 0 ) );

const intentResponse = {
	token: 'nonce',
	client_secret: 'secret',
	intent_type: 'PaymentIntent',
	intent_fingerprint: 'fingerprint',
	intent_id: 'pi_test',
	intent_paid: false,
};

let form;
let utils;
let loading;
let paymentElement;
let stripe;

const loadForm = () => {
	document.body.innerHTML = `
		<div class="edd_cart_total"><span class="edd_cart_amount" data-total="12"></span></div>
		<form id="edd_purchase_form">
			<input id="edd-process-stripe-token" data-timestamp="1" data-token="token">
			<input id="edd-process-checkout-nonce" value="">
			<div id="edd-stripe-payment-element"></div>
			<button type="submit" id="edd-purchase-button"></button>
		</form>
	`;

	paymentElement = { update: jest.fn() };
	stripe = {
		elementMounted: true,
		paymentElement,
		configuredElement: {},
		createPaymentMethod: jest.fn( () => new Promise( () => {} ) ),
		confirmPayment: jest.fn( () => new Promise( () => {} ) ),
	};

	globalThis.$ = require( 'jquery' );
	globalThis.eddStripe = stripe;
	globalThis.edd_stripe_vars = {
		successPageUri: 'https://example.test/success',
		failurePageUri: 'https://example.test/failure',
		generic_error: 'Error',
		elementsCustomizations: { i18n: { errorMessages: {} } },
	};
	globalThis.edd_global_vars = { checkout_error_anchor: '#edd-purchase-button' };

	jest.isolateModules( () => {
		utils = require( 'utils' );
		loading = require( '@easy-digital-downloads/cart-loading' );
		form = require( '../../assets/src/js/frontend/gateways/stripe/payment-elements/contexts/checkout/form.js' );
	} );

	utils.apiRequest.mockImplementation( async ( action ) => {
		switch ( action ) {
			case 'edds_process_purchase_form':
				return intentResponse;
			case 'edds_payment_elements_rate_limit_tick':
				return { is_at_limit: false };
			default:
				throw new Error( `Unexpected request: ${ action }` );
		}
	} );

	form.paymentForm();
	form.enableForm();
};

const button = () => document.getElementById( 'edd-purchase-button' );

const click = () => {
	// Mirrors the reported case where something re-enabled the button mid-payment.
	button().disabled = false;
	button().dispatchEvent( new Event( 'click' ) );
};

describe( 'Stripe purchase in flight', () => {
	beforeEach( loadForm );

	afterEach( () => {
		document.body.innerHTML = '';
		delete globalThis.eddStripe;
		delete globalThis.edd_stripe_vars;
		delete globalThis.edd_global_vars;
		delete globalThis.$;
		jest.clearAllMocks();
	} );

	it( 'ignores a second click while a purchase is in flight', async () => {
		click();
		click();
		await flush();

		expect( stripe.createPaymentMethod ).toHaveBeenCalledTimes( 1 );
		expect( form.isPurchaseInFlight() ).toBe( true );
	} );

	it( 'accepts a new click after the payment method is declined', async () => {
		stripe.createPaymentMethod.mockResolvedValueOnce( { error: { message: 'Declined' } } );

		click();
		await flush();

		expect( form.isPurchaseInFlight() ).toBe( false );
		expect( button().disabled ).toBe( false );

		click();
		await flush();

		expect( stripe.createPaymentMethod ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'accepts a new click after confirmation fails', async () => {
		stripe.createPaymentMethod.mockResolvedValueOnce( { paymentMethod: { id: 'pm_test' } } );
		stripe.confirmPayment.mockResolvedValueOnce( { error: { message: 'Declined', code: 'card_declined' } } );

		click();
		await flush();

		expect( form.isPurchaseInFlight() ).toBe( false );
		expect( button().disabled ).toBe( false );

		click();
		await flush();

		expect( stripe.createPaymentMethod ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'accepts a new click after the completion request fails', async () => {
		stripe.createPaymentMethod.mockResolvedValueOnce( { paymentMethod: { id: 'pm_test' } } );
		stripe.confirmPayment.mockResolvedValueOnce( {} );
		utils.apiRequest.mockImplementation( async ( action ) => {
			if ( 'edds_process_purchase_form' === action ) {
				return intentResponse;
			}
			throw { message: 'Completion failed' };
		} );

		click();
		await flush();

		expect( form.isPurchaseInFlight() ).toBe( false );
		expect( button().disabled ).toBe( false );

		click();
		await flush();

		expect( stripe.createPaymentMethod ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'prevents the native form submit for a click while a purchase is in flight', async () => {
		click();
		button().disabled = false;
		const lateClick = new MouseEvent( 'click', { bubbles: true, cancelable: true } );

		button().dispatchEvent( lateClick );
		await flush();

		expect( lateClick.defaultPrevented ).toBe( true );
	} );

	it( 'locks the purchase button again after a click while a purchase is in flight', async () => {
		click();
		button().disabled = false;
		button().dispatchEvent( new MouseEvent( 'click', { bubbles: true, cancelable: true } ) );
		await flush();

		expect( button().disabled ).toBe( true );
		expect( button().getAttribute( 'data-edd-button-state' ) ).toBe( 'updating' );
	} );

	it( 'leaves the button disabled when enableForm runs mid-purchase', () => {
		click();

		form.enableForm();

		expect( form.isPurchaseInFlight() ).toBe( true );
		expect( button().disabled ).toBe( true );
		expect( button().getAttribute( 'data-edd-button-state' ) ).toBe( 'updating' );
	} );

	it( 'begins the purchase loading token with a 120 second timeout', () => {
		click();

		expect( loading.beginLoading ).toHaveBeenCalledWith( 'stripe-pe', { timeout: PURCHASE_LOADING_TIMEOUT } );
	} );

	it( 'ends a default loading token already held when the purchase begins', () => {
		form.updateForm();
		const defaultToken = loading.beginLoading.mock.results[ 0 ].value;

		click();

		expect( loading.endLoading ).toHaveBeenCalledWith( defaultToken );
		expect( loading.beginLoading ).toHaveBeenLastCalledWith( 'stripe-pe', { timeout: PURCHASE_LOADING_TIMEOUT } );
	} );

	it( 'ends the loading token when the purchase fails', async () => {
		stripe.createPaymentMethod.mockResolvedValueOnce( { error: { message: 'Declined' } } );

		click();
		const purchaseToken = loading.beginLoading.mock.results[ 0 ].value;
		await flush();

		expect( loading.endLoading ).toHaveBeenCalledWith( purchaseToken );
	} );

	it( 'does not block other keys on the purchase button while a purchase is in flight', async () => {
		click();
		const tabKey = new KeyboardEvent( 'keydown', { key: 'Tab', bubbles: true, cancelable: true } );

		button().dispatchEvent( tabKey );
		await flush();

		expect( tabKey.defaultPrevented ).toBe( false );
	} );

	it( 'ends the loading token when a purchase fails at the error limit', async () => {
		stripe.isAtFailureLimit = true;
		stripe.createPaymentMethod.mockResolvedValueOnce( { error: { message: 'Declined' } } );

		click();
		const purchaseToken = loading.beginLoading.mock.results[ 0 ].value;
		await flush();

		expect( loading.endLoading ).toHaveBeenCalledWith( purchaseToken );
	} );

	it( 'accepts a new click after the page is restored from the back/forward cache mid-purchase', async () => {
		click();
		expect( form.isPurchaseInFlight() ).toBe( true );

		const restored = new Event( 'pageshow' );
		restored.persisted = true;
		globalThis.dispatchEvent( restored );

		expect( form.isPurchaseInFlight() ).toBe( false );
		expect( button().disabled ).toBe( false );

		click();
		await flush();

		expect( stripe.createPaymentMethod ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'keeps the purchase locked when a page that was not restored from the cache is shown', () => {
		click();

		const shown = new Event( 'pageshow' );
		shown.persisted = false;
		globalThis.dispatchEvent( shown );

		expect( form.isPurchaseInFlight() ).toBe( true );
		expect( button().disabled ).toBe( true );
	} );
} );
