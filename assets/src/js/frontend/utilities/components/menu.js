/**
 * Opens a closed menu or closes an open one, closing any other open menu.
 *
 * @since 3.7.4
 * @param {HTMLElement} trigger The menu's trigger; its `aria-controls` names the list.
 * @return {void}
 */
export function toggleMenu( trigger ) {
	const isOpening = 'true' !== trigger.getAttribute( 'aria-expanded' );

	closeMenus( { keep: trigger } );
	setMenuOpen( trigger, isOpening );
}

/**
 * Closes every open menu.
 *
 * @since 3.7.4
 * @param {Object}      [options]           Options.
 * @param {HTMLElement} [options.keep]      A trigger to leave as it is.
 * @param {boolean}     [options.focusBack] Whether to return focus to the closed menu's trigger.
 * @return {void}
 */
export function closeMenus( { keep = null, focusBack = false } = {} ) {
	document.querySelectorAll( '.edd-menu__trigger[aria-expanded="true"]' ).forEach( ( trigger ) => {
		if ( trigger === keep ) {
			return;
		}

		setMenuOpen( trigger, false );
		if ( focusBack ) {
			trigger.focus();
		}
	} );
}

/**
 * Shows or hides a menu's list and updates its trigger.
 *
 * @param {HTMLElement} trigger  The menu's trigger.
 * @param {boolean}     isOpen   Whether the menu should be open.
 * @return {void}
 */
function setMenuOpen( trigger, isOpen ) {
	const list = document.getElementById( trigger.getAttribute( 'aria-controls' ) ?? '' );
	if ( ! list ) {
		return;
	}

	list.hidden = ! isOpen;
	trigger.setAttribute( 'aria-expanded', isOpen ? 'true' : 'false' );
}
