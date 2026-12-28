/**
 * Internal dependencies
 */
import { setupEddModal } from '@easy-digital-downloads/modal';

/**
 * Initializes the resend receipt modal and email selector.
 */
document.addEventListener( 'DOMContentLoaded', function () {
	const sendEmailButton = document.getElementById( 'edd-resend-receipt' );
	if ( ! sendEmailButton?.getAttribute( 'href' ) ) {
		return;
	}

	const confirmLink = document.getElementById( 'edd-resend-receipt-confirm' );
	const emailSelect = document.querySelector( '.edd-order-resend-receipt-email' );

	// Move dialog to body so it isn't constrained by a hidden tab panel.
	const dialog = document.getElementById( 'edd-resend-receipt-dialog' );
	if ( dialog ) {
		document.body.appendChild( dialog );
	}

	// Keep the resend URL in sync with the email selector.
	if ( emailSelect ) {
		const updateUrl = function () {
			const url = new URL( sendEmailButton.href );
			url.searchParams.set( 'email', emailSelect.value );
			const decoded = decodeURIComponent( url.toString() );
			sendEmailButton.href = decoded;
			if ( confirmLink ) {
				confirmLink.href = decoded;
			}
		};

		emailSelect.addEventListener( 'change', updateUrl );
		updateUrl();
	}

	// Set up the modal.
	setupEddModal( {
		trigger: '#edd-resend-receipt',
		dialogId: 'edd-resend-receipt-dialog',
	} );
} );
