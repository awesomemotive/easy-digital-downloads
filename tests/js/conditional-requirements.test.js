// Run from the plugin root: npm run test:unit

import { updateSelectRequirements } from '../../assets/src/js/admin/components/conditionals/requirements.js';

// The Trust Cloudflare row shows for two of the three IP Address Detection modes; hiding it in
// either leaves a store behind Cloudflare unable to opt in.
const renderTrustCloudflareRow = () => {
	document.body.innerHTML = `
		<table><tbody><tr id="trust-cloudflare" class="edd-requires edd-requires__ip_address_detection edd-requires__ip_address_detection-auto edd-requires__ip_address_detection-custom"></tr></tbody></table>
	`;

	return document.getElementById( 'trust-cloudflare' );
};

describe( 'updateSelectRequirements with several values', () => {
	test.each( [ 'auto', 'custom' ] )( 'shows the row for %s', ( mode ) => {
		const row = renderTrustCloudflareRow();

		updateSelectRequirements( 'ip_address_detection', mode );

		expect( row.classList.contains( 'edd-hidden' ) ).toBe( false );
	} );

	test( 'hides the row for a value it does not list', () => {
		const row = renderTrustCloudflareRow();

		updateSelectRequirements( 'ip_address_detection', 'direct' );

		expect( row.classList.contains( 'edd-hidden' ) ).toBe( true );
		expect( row.classList.contains( 'edd-hidden--required' ) ).toBe( true );
	} );

	test( 'shows the row again when the select returns to a listed value', () => {
		const row = renderTrustCloudflareRow();

		updateSelectRequirements( 'ip_address_detection', 'direct' );
		updateSelectRequirements( 'ip_address_detection', 'custom' );

		expect( row.classList.contains( 'edd-hidden' ) ).toBe( false );
	} );
} );
