/**
 * Shared component behavior: dialogs, tabs and disclosure menus.
 *
 * Listeners are delegated from the document, so markup added after load works
 * without setup.
 *
 * @package EDD/Assets/JS
 * @since   3.7.4
 */

import { openDialog, closeDialog } from './utilities/components/dialog';
import { activateTab, getTargetTab } from './utilities/components/tabs';
import { toggleMenu, closeMenus } from './utilities/components/menu';

// A drag that starts in a field and ends on the backdrop still clicks the dialog; only a press that starts there closes it.
let isPressOnBackdrop = false;

document.addEventListener( 'pointerdown', ( event ) => {
	isPressOnBackdrop = event.target.matches( 'dialog.edd-dialog' );
} );

document.addEventListener( 'click', ( event ) => {
	const menuTrigger = event.target.closest( '.edd-menu__trigger' );
	if ( menuTrigger ) {
		toggleMenu( menuTrigger );
		return;
	}

	// Close menus before an item opens a dialog, so the dialog returns focus to the menu's trigger.
	closeMenus( { focusBack: !! event.target.closest( '.edd-menu__item' ) } );

	const dialogTrigger = event.target.closest( '[data-edd-dialog]' );
	if ( dialogTrigger ) {
		const dialog = document.getElementById( dialogTrigger.dataset.eddDialog );
		if ( dialog && typeof dialog.showModal === 'function' ) {
			event.preventDefault();
			openDialog( dialog );
		}
		return;
	}

	// The inner wrapper fills the dialog, so a click on the dialog itself is on the backdrop.
	const isBackdropClick = isPressOnBackdrop && event.target.matches( 'dialog.edd-dialog' );
	if ( isBackdropClick || event.target.closest( '[data-edd-dialog-close]' ) ) {
		closeDialog( event.target.closest( 'dialog' ) );
		return;
	}

	const tab = event.target.closest( '.edd-tabs__tab' );
	if ( tab ) {
		activateTab( tab );
	}
} );

document.addEventListener( 'keydown', ( event ) => {
	// Only an open menu takes Escape; otherwise it still closes an enclosing dialog.
	if ( 'Escape' === event.key && event.target.closest( '.edd-menu' )?.querySelector( '.edd-menu__trigger[aria-expanded="true"]' ) ) {
		event.preventDefault();
		closeMenus( { focusBack: true } );
		return;
	}

	const tab = event.target.closest( '.edd-tabs__tab' );
	// Leave modified arrows to the browser (Alt+Left is Back).
	if ( ! tab || event.altKey || event.ctrlKey || event.metaKey ) {
		return;
	}

	const target = getTargetTab( tab, event.key );
	if ( target ) {
		event.preventDefault();
		activateTab( target );
		target.focus();
	}
} );

document.addEventListener( 'focusin', ( event ) => {
	closeMenus( { keep: event.target.closest( '.edd-menu' )?.querySelector( '.edd-menu__trigger' ) } );
} );
