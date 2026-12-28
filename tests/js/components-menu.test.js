// Run from the plugin root: npm run test:unit

import '../../assets/src/js/frontend/components.entry';

let manageTrigger;
let manageList;
let accountTrigger;
let accountList;
let outsideButton;

beforeEach( () => {
	document.body.innerHTML = `
		<div class="edd-menu">
			<button type="button" class="edd-menu__trigger" aria-expanded="false" aria-controls="edd-test-manage">Manage</button>
			<ul class="edd-menu__list" id="edd-test-manage" hidden>
				<li><button type="button" class="edd-menu__item">Upgrade license</button></li>
			</ul>
		</div>
		<div class="edd-menu">
			<button type="button" class="edd-menu__trigger" aria-expanded="false" aria-controls="edd-test-account">Account</button>
			<ul class="edd-menu__list" id="edd-test-account" hidden>
				<li><button type="button" class="edd-menu__item">Edit profile</button></li>
			</ul>
		</div>
		<button type="button" id="edd-test-outside">Elsewhere</button>`;

	[ manageTrigger, accountTrigger ] = document.querySelectorAll( '.edd-menu__trigger' );
	manageList = document.getElementById( 'edd-test-manage' );
	accountList = document.getElementById( 'edd-test-account' );
	outsideButton = document.getElementById( 'edd-test-outside' );
} );

afterEach( () => {
	document.body.innerHTML = '';
} );

/**
 * Asserts whether a menu is open, by both its list and its trigger.
 *
 * @param {HTMLElement} trigger The menu's trigger.
 * @param {HTMLElement} list    The menu's list.
 * @param {boolean}     isOpen  Whether the menu should be open.
 */
function expectOpen( trigger, list, isOpen ) {
	expect( list.hidden ).toBe( ! isOpen );
	expect( trigger.getAttribute( 'aria-expanded' ) ).toBe( isOpen ? 'true' : 'false' );
}

describe( 'disclosure menu', () => {
	it( 'opens from its trigger', () => {
		manageTrigger.click();

		expectOpen( manageTrigger, manageList, true );
	} );

	it( 'closes when its trigger is clicked again', () => {
		manageTrigger.click();
		manageTrigger.click();

		expectOpen( manageTrigger, manageList, false );
	} );

	it( 'closes any other open menu when it opens', () => {
		manageTrigger.click();
		accountTrigger.click();

		expectOpen( manageTrigger, manageList, false );
		expectOpen( accountTrigger, accountList, true );
	} );

	it( 'closes on Escape and returns focus to its trigger', () => {
		manageTrigger.click();
		const item = manageList.querySelector( '.edd-menu__item' );
		item.focus();

		const event = new globalThis.KeyboardEvent( 'keydown', { key: 'Escape', bubbles: true, cancelable: true } );
		item.dispatchEvent( event );

		expectOpen( manageTrigger, manageList, false );
		expect( document.activeElement ).toBe( manageTrigger );
	} );

	it( 'returns focus to its trigger when an item is chosen, so a dialog the item opens restores focus there', () => {
		manageTrigger.click();
		manageList.querySelector( '.edd-menu__item' ).click();

		expectOpen( manageTrigger, manageList, false );
		expect( document.activeElement ).toBe( manageTrigger );
	} );

	it( 'closes without taking focus when the page is clicked outside it', () => {
		manageTrigger.click();
		// A jsdom click does not move focus, so this reaches the click handler rather than focusin.
		outsideButton.click();

		expectOpen( manageTrigger, manageList, false );
		expect( document.activeElement ).not.toBe( manageTrigger );
	} );

	it( 'closes when keyboard focus moves outside it', () => {
		manageTrigger.click();
		outsideButton.focus();

		expectOpen( manageTrigger, manageList, false );
	} );

	it( 'closes when keyboard focus moves into another menu, so Escape there does not jump back', () => {
		manageTrigger.click();
		accountTrigger.focus();

		expectOpen( manageTrigger, manageList, false );
	} );

	it( 'leaves Escape to an enclosing dialog when its own menu is closed', () => {
		manageTrigger.focus();

		const event = new globalThis.KeyboardEvent( 'keydown', { key: 'Escape', bubbles: true, cancelable: true } );
		manageTrigger.dispatchEvent( event );

		expect( event.defaultPrevented ).toBe( false );
	} );
} );
