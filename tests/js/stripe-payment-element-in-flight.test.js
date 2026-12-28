// Run from the plugin root: npm run test:unit

jest.mock(
	'utils',
	() => ( {
		fieldValueOrNull: jest.fn( () => null ),
		consoleOutput: jest.fn(),
		unescapeCSSValue: jest.fn( ( value ) => value ),
	} ),
	{ virtual: true }
);
jest.mock( 'utils/globals.js', () => ( { getGlobal: jest.fn( () => '#edd-stripe-payment-element' ) } ), { virtual: true } );
jest.mock(
	'@easy-digital-downloads/cart-loading',
	() => ( {
		beginLoading: jest.fn(),
		endLoading: jest.fn(),
		isLoading: jest.fn( () => false ),
	} ),
	{ virtual: true }
);
jest.mock( '../../assets/src/js/frontend/gateways/stripe/payment-elements/contexts/checkout/form.js', () => ( {
	isStripeSelectedGateway: jest.fn( () => true ),
	isPurchaseInFlight: jest.fn( () => false ),
	disableForm: jest.fn(),
	updateForm: jest.fn(),
	enableForm: jest.fn(),
} ) );

let formModule;
let paymentElement;
let changeHandler;
let configuredElement;

const mountElement = () => {
	document.body.innerHTML = `
		<div class="edd_cart_total"><span class="edd_cart_amount" data-total="12"></span></div>
		<form id="edd_purchase_form">
			<div id="edd-stripe-payment-element"></div>
			<button type="submit" id="edd-purchase-button"></button>
		</form>
	`;

	paymentElement = {
		mount: jest.fn(),
		on: jest.fn( ( eventName, handler ) => {
			if ( 'change' === eventName ) {
				changeHandler = handler;
			}
		} ),
	};
	configuredElement = {
		create: jest.fn( () => paymentElement ),
		update: jest.fn(),
	};

	globalThis.eddStripe = { elements: jest.fn( () => configuredElement ) };
	globalThis.edd_stripe_vars = {
		currency: 'USD',
		store_name: 'Store',
		is_zero_decimal: 'false',
		elementsCustomizations: {
			fonts: [],
			payment_method_configuration: '',
			paymentMethodTypes: [],
			rules: {},
			variables: {},
			labels: 'above',
			i18n: { errorMessages: {} },
		},
	};

	jest.isolateModules( () => {
		formModule = require( '../../assets/src/js/frontend/gateways/stripe/payment-elements/contexts/checkout/form.js' );
		require( '../../assets/src/js/frontend/gateways/stripe/payment-elements/index.js' ).createAndMountElement();
	} );
};

const flush = () => new Promise( ( resolve ) => setTimeout( resolve, 0 ) );

describe( 'Payment Element while a purchase is in flight', () => {
	beforeEach( mountElement );

	afterEach( () => {
		document.body.innerHTML = '';
		delete globalThis.eddStripe;
		delete globalThis.edd_stripe_vars;
		jest.clearAllMocks();
	} );

	it( 'does not update the form on a change event', () => {
		formModule.isPurchaseInFlight.mockReturnValue( true );

		changeHandler( { complete: true } );

		expect( formModule.updateForm ).not.toHaveBeenCalled();
		expect( formModule.enableForm ).not.toHaveBeenCalled();
	} );

	it( 'updates the form on a change event when no purchase is in flight', () => {
		formModule.isPurchaseInFlight.mockReturnValue( false );

		changeHandler( { complete: true } );

		expect( formModule.updateForm ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'does not update the form when the amount changes', async () => {
		formModule.isPurchaseInFlight.mockReturnValue( true );

		document.dispatchEvent( new Event( 'edd:cart-updated' ) );
		await flush();

		expect( formModule.updateForm ).not.toHaveBeenCalled();
	} );

	it( 'still gives the Payment Element the new amount when the amount changes mid-purchase', async () => {
		formModule.isPurchaseInFlight.mockReturnValue( true );

		document.dispatchEvent( new Event( 'edd:cart-updated' ) );
		await flush();

		expect( configuredElement.update ).toHaveBeenCalledWith( { amount: 1200 } );
	} );

	it( 'updates the form when the amount changes and no purchase is in flight', async () => {
		formModule.isPurchaseInFlight.mockReturnValue( false );

		document.dispatchEvent( new Event( 'edd:cart-updated' ) );
		await flush();

		expect( formModule.updateForm ).toHaveBeenCalledTimes( 1 );
	} );
} );
