// Run from the plugin root: npm run test:unit

import '../../assets/src/js/frontend/components.entry';

let tabList;
let sitesTab;
let downloadsTab;
let billingTab;

beforeEach( () => {
	document.body.innerHTML = `
		<div class="edd-tabs" role="tablist">
			<button type="button" class="edd-tabs__tab" role="tab" aria-selected="true" aria-controls="edd-test-sites" id="edd-test-sites-tab">Sites</button>
			<button type="button" class="edd-tabs__tab" role="tab" aria-selected="false" aria-controls="edd-test-downloads" id="edd-test-downloads-tab" tabindex="-1">Downloads</button>
			<button type="button" class="edd-tabs__tab" role="tab" aria-selected="false" aria-controls="edd-test-billing" id="edd-test-billing-tab" tabindex="-1">Billing</button>
		</div>
		<div class="edd-tabs__panel" role="tabpanel" id="edd-test-sites" aria-labelledby="edd-test-sites-tab"></div>
		<div class="edd-tabs__panel" role="tabpanel" id="edd-test-downloads" aria-labelledby="edd-test-downloads-tab" hidden></div>
		<div class="edd-tabs__panel" role="tabpanel" id="edd-test-billing" aria-labelledby="edd-test-billing-tab" hidden></div>`;

	tabList = document.querySelector( '[role="tablist"]' );
	[ sitesTab, downloadsTab, billingTab ] = tabList.querySelectorAll( '.edd-tabs__tab' );
} );

afterEach( () => {
	document.body.innerHTML = '';
} );

/**
 * Presses a key on a tab, as the browser does when the tab has focus.
 *
 * @param {HTMLElement} tab       The focused tab.
 * @param {string}      key       The key.
 * @param {Object}      modifiers Modifier flags, such as `altKey`.
 * @return {KeyboardEvent} The dispatched event.
 */
function pressKey( tab, key, modifiers = {} ) {
	const event = new globalThis.KeyboardEvent( 'keydown', { key, bubbles: true, cancelable: true, ...modifiers } );
	tab.dispatchEvent( event );

	return event;
}

/**
 * Asserts that exactly one tab is selected, focusable and showing its panel.
 *
 * @param {HTMLElement} selectedTab The tab that should be selected.
 */
function expectSelected( selectedTab ) {
	tabList.querySelectorAll( '.edd-tabs__tab' ).forEach( ( tab ) => {
		const isSelected = tab === selectedTab;
		const panel = document.getElementById( tab.getAttribute( 'aria-controls' ) );

		expect( tab.getAttribute( 'aria-selected' ) ).toBe( isSelected ? 'true' : 'false' );
		expect( tab.tabIndex ).toBe( isSelected ? 0 : -1 );
		expect( panel.hidden ).toBe( ! isSelected );
	} );
}

describe( 'tabs', () => {
	it( 'selects a clicked tab and shows only its panel', () => {
		downloadsTab.click();

		expectSelected( downloadsTab );
	} );

	it( 'moves selection and focus to the next tab on the right arrow', () => {
		sitesTab.focus();
		pressKey( sitesTab, 'ArrowRight' );

		expectSelected( downloadsTab );
		expect( document.activeElement ).toBe( downloadsTab );
	} );

	it( 'wraps from the last tab to the first on the right arrow', () => {
		pressKey( billingTab, 'ArrowRight' );

		expectSelected( sitesTab );
	} );

	it( 'wraps from the first tab to the last on the left arrow', () => {
		pressKey( sitesTab, 'ArrowLeft' );

		expectSelected( billingTab );
	} );

	it( 'jumps to the first and last tabs on Home and End', () => {
		pressKey( downloadsTab, 'End' );
		expectSelected( billingTab );

		pressKey( billingTab, 'Home' );
		expectSelected( sitesTab );
	} );

	it( 'reverses the arrow keys in a right-to-left tab list', () => {
		tabList.querySelectorAll( '.edd-tabs__tab' ).forEach( ( tab ) => {
			tab.style.direction = 'rtl';
		} );

		pressKey( sitesTab, 'ArrowRight' );

		expectSelected( billingTab );
	} );

	it( 'leaves a modified arrow to the browser, since Alt+Left is Back', () => {
		const event = pressKey( downloadsTab, 'ArrowLeft', { altKey: true } );

		expectSelected( sitesTab );
		expect( event.defaultPrevented ).toBe( false );
	} );

	it( 'leaves keys that do not move between tabs to the browser', () => {
		const event = pressKey( sitesTab, 'ArrowDown' );

		expectSelected( sitesTab );
		expect( event.defaultPrevented ).toBe( false );
	} );
} );
