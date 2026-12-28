// Run from the plugin root: npm run test:unit

import '../../assets/src/js/frontend/components.entry';

let dialog;
let field;

beforeEach( () => {
	document.body.innerHTML = `
		<dialog class="edd-dialog" id="edd-test-dialog">
			<div class="edd-dialog__inner">
				<input type="text" class="edd-input" />
				<button type="button" data-edd-dialog-close>Cancel</button>
			</div>
		</dialog>`;

	dialog = document.getElementById( 'edd-test-dialog' );
	field = dialog.querySelector( 'input' );

	// jsdom has no modal dialog support.
	dialog.close = jest.fn();
} );

afterEach( () => {
	document.body.innerHTML = '';
} );

/**
 * Presses on one element and releases on another; the browser sends the click to their nearest common ancestor.
 *
 * @param {HTMLElement} pressTarget   Where the pointer goes down.
 * @param {HTMLElement} releaseTarget Where the click lands.
 */
function pressAndRelease( pressTarget, releaseTarget ) {
	pressTarget.dispatchEvent( new globalThis.MouseEvent( 'pointerdown', { bubbles: true } ) );
	releaseTarget.dispatchEvent( new globalThis.MouseEvent( 'click', { bubbles: true } ) );
}

describe( 'dialog backdrop', () => {
	it( 'closes when the press starts and ends on the backdrop', () => {
		pressAndRelease( dialog, dialog );

		expect( dialog.close ).toHaveBeenCalled();
	} );

	it( 'stays open when a text selection is dragged from a field onto the backdrop', () => {
		pressAndRelease( field, dialog );

		expect( dialog.close ).not.toHaveBeenCalled();
	} );

	it( 'still closes from a close button activated by keyboard, which sends no pointer press', () => {
		dialog.querySelector( '[data-edd-dialog-close]' ).dispatchEvent( new globalThis.MouseEvent( 'click', { bubbles: true } ) );

		expect( dialog.close ).toHaveBeenCalled();
	} );
} );
