/**
 * Opens a dialog and moves focus to its title.
 *
 * The title takes focus rather than the first field because script focus shows a
 * field's focus ring even after a mouse click. The title needs `tabindex="-1"`.
 *
 * @since 3.7.4
 * @param {HTMLDialogElement} dialog The dialog.
 * @return {void}
 */
export function openDialog( dialog ) {
	dialog.showModal();
	dialog.querySelector( '.edd-dialog__title' )?.focus();
}

/**
 * Closes a dialog. The browser returns focus to the control that opened it.
 *
 * @since 3.7.4
 * @param {HTMLDialogElement|null} dialog The dialog.
 * @return {void}
 */
export function closeDialog( dialog ) {
	dialog?.close();
}
