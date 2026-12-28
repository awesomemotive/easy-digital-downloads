/**
 * Selects a tab and shows its panel, with a roving tabindex across the tab list.
 *
 * @since 3.7.4
 * @param {HTMLElement} tab The tab to select; its `aria-controls` names the panel.
 * @return {void}
 */
export function activateTab( tab ) {
	getTabs( tab ).forEach( ( sibling ) => {
		const isSelected = sibling === tab;
		sibling.setAttribute( 'aria-selected', isSelected ? 'true' : 'false' );
		sibling.tabIndex = isSelected ? 0 : -1;

		const panel = document.getElementById( sibling.getAttribute( 'aria-controls' ) ?? '' );
		if ( panel ) {
			panel.hidden = ! isSelected;
		}
	} );
}

/**
 * Gets the tab a key press moves to: Left and Right step and wrap, Home and End jump.
 *
 * @since 3.7.4
 * @param {HTMLElement} tab The focused tab.
 * @param {string}      key The pressed key.
 * @return {HTMLElement|null} The tab to move to, or null when the key does not move.
 */
export function getTargetTab( tab, key ) {
	const tabs = getTabs( tab );
	const index = tabs.indexOf( tab );
	const isRtl = 'rtl' === getComputedStyle( tab ).direction;
	const step = { ArrowRight: isRtl ? -1 : 1, ArrowLeft: isRtl ? 1 : -1 }[ key ];

	if ( step ) {
		return tabs[ ( index + step + tabs.length ) % tabs.length ];
	}
	if ( 'Home' === key ) {
		return tabs[ 0 ];
	}
	if ( 'End' === key ) {
		return tabs[ tabs.length - 1 ];
	}

	return null;
}

/**
 * Gets every tab in the same tab list.
 *
 * @param {HTMLElement} tab A tab.
 * @return {HTMLElement[]} The tabs, in order.
 */
function getTabs( tab ) {
	return Array.from( tab.closest( '[role="tablist"]' )?.querySelectorAll( '.edd-tabs__tab' ) ?? [ tab ] );
}
