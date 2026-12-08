import { test, expect } from '@playwright/test';
import { createActiveSeason, logInAdmin, rejectCookies, signUpStudent, submitExperience } from './helpers.js';

// Campus Ambassador Program (docs/ambassador-program-spec.md). Phase 1: an admin runs a season and
// adds an ambassador; a friend opens the ambassador's link, signs up and submits; the review queue
// names the ambassador.

test.describe.configure( { mode: 'serial', timeout: 300_000 } );

test( 'an ambassador link credits the experience a friend submits', async ( { browser }, testInfo ) => {
	const run = `${ testInfo.project.name }-${ Date.now() }`;

	const ambassador = await ( await browser.newContext() ).newPage();
	const admin = await ( await browser.newContext() ).newPage();
	const friend = await ( await browser.newContext() ).newPage();
	for ( const page of [ ambassador, admin, friend ] ) {
		await rejectCookies( page );
	}

	const { email } = await signUpStudent( ambassador, `amb-${ run }` );

	await logInAdmin( admin );
	await createActiveSeason( admin, `Season ${ run }` );
	const season = admin.locator( 'tr', { hasText: `Season ${ run }` } ).getByRole( 'link', { name: `Season ${ run }` } );
	const seasonId = new URL( await season.getAttribute( 'href' ) ).searchParams.get( 'season' );

	await admin.goto( `/wp-admin/admin.php?page=internfeel-ambassadors&tab=ambassadors&season=${ seasonId }` );
	await admin.getByLabel( 'Student’s email' ).fill( email );
	await admin.getByRole( 'button', { name: 'Add to this season' } ).click();
	await expect( admin.locator( '.notice-success' ) ).toContainText( 'is now an ambassador' );
	const code = ( await admin.locator( 'tbody tr' ).last().locator( 'code' ).textContent() ).trim();

	// The link is never cached, keeps the code in a cookie and sends the visitor to share.
	const response = await friend.goto( `/r/a/${ code }/` );
	expect( response.ok() ).toBeTruthy();
	await expect( friend ).toHaveURL( /\/login\/\?redirect_to=.*submit/ );
	const cookie = ( await friend.context().cookies() ).find( ( c ) => c.name === 'if_amb' );
	expect( cookie?.value ).toBe( code );
	expect( cookie?.httpOnly ).toBe( true );

	await signUpStudent( friend, `friend-${ run }` );
	const title = await submitExperience( friend, `Contoso ${ run }` );

	await admin.goto( '/wp-admin/admin.php?page=internfeel-review' );
	await expect( admin.locator( '.if-review__item', { hasText: title } ).locator( '.if-review__amb' ) ).toContainText( 'Ambassador referral: Priya Sharma' );

	// The click and the sign-up show on the Ambassadors tab.
	await admin.goto( `/wp-admin/admin.php?page=internfeel-ambassadors&tab=ambassadors&season=${ seasonId }` );
	const row = admin.locator( 'tbody tr', { hasText: code } );
	await expect( row.locator( 'td' ).nth( 4 ) ).toHaveText( '1' );
	await expect( row.locator( 'td' ).nth( 5 ) ).toHaveText( '1' );
} );
