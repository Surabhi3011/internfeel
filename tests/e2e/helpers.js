import { expect } from '@playwright/test';

/**
 * Answer the CookieYes banner as a privacy-minded visitor would; it can cover buttons on small screens.
 *
 * @param {import('@playwright/test').Page} page
 */
export async function rejectCookies( page ) {
	await page.addLocatorHandler( page.getByRole( 'button', { name: 'Reject All' } ), async ( button ) => {
		await button.click();
	} );
}

/**
 * Sign up a new student and complete the first-sign-in profile.
 *
 * @param {import('@playwright/test').Page} page
 * @param {string} label Distinguishes the email address, e.g. the test project's name.
 * @return {Promise<{email: string, password: string}>}
 */
export async function signUpStudent( page, label ) {
	const email = `student.${ label }.${ Date.now() }@example.com`;
	const password = 'a long enough password';

	await page.goto( '/signup/' );
	await page.getByLabel( 'Full name' ).fill( 'Priya Sharma' );
	await page.getByLabel( 'Email' ).fill( email );
	await page.getByLabel( 'Password' ).fill( password );
	await page.getByRole( 'button', { name: 'Create account' } ).click();
	// No profile step: straight to the dashboard.
	await expect( page ).toHaveURL( /\/dashboard\//, { timeout: 60_000 } );

	return { email, password };
}

/**
 * Fill in the rest of the profile from the dashboard's Profile tab (needed before submitting).
 *
 * @param {import('@playwright/test').Page} page
 */
export async function completeProfile( page ) {
	await page.goto( '/dashboard/#profile' );
	const panel = page.locator( '#if-panel-profile' );
	await panel.getByLabel( 'College' ).fill( 'IIT Bombay' );
	await panel.getByLabel( 'Course' ).fill( 'BTech Computer Science' );
	await panel.getByLabel( 'Graduation year' ).fill( '2027' );
	await panel.getByText( 'No', { exact: true } ).click();
	await panel.getByRole( 'button', { name: /Save|Go to your dashboard/ } ).click();
	// Saving reloads the dashboard, which is slow the first time on Playground.
	await expect( page.locator( '.if-dash__reminder' ) ).toHaveCount( 0, { timeout: 60_000 } );
}

// A 1×1 PNG, so a proof upload passes the real-type check.
export const PNG = Buffer.from( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64' );

/**
 * Submit a complete experience with proof, as a signed-in student.
 *
 * @param {import('@playwright/test').Page} page
 * @param {string} organisation Unique per run, so the admin can find it in the queue.
 * @return {Promise<string>} The experience's title.
 */
export async function submitExperience( page, organisation ) {
	await completeProfile( page );
	await page.goto( '/submit/' );
	await page.getByLabel( 'Organisation' ).fill( organisation );
	await page.getByLabel( 'Programme or role' ).fill( 'Summer Research Fellowship' );
	await page.getByText( 'Research', { exact: true } ).click();
	await page.getByLabel( 'Field' ).fill( 'Electronics' );
	await page.getByText( 'On-site', { exact: true } ).click();
	await page.getByLabel( 'City' ).fill( 'Bengaluru' );
	await page.getByLabel( 'Start month' ).fill( '2026-05' );
	await page.getByLabel( 'Duration in weeks' ).fill( '8' );
	await page.getByText( 'Paid', { exact: true } ).click();
	await page.getByLabel( 'Stipend a month' ).fill( '15000' );
	await page.locator( 'input[name="selection_difficulty"][value="4"]' ).check( { force: true } );
	await page.getByRole( 'button', { name: 'Next: your story' } ).click();

	await expect( page.getByRole( 'heading', { name: 'Your story' } ) ).toBeVisible();
	for ( let q = 1; q <= 5; q++ ) {
		await page.locator( `textarea[name="story[q${ q }]"]` ).fill( `Answer ${ q }: what happened, in enough detail to help.` );
	}
	await page.getByRole( 'button', { name: 'Next: ratings and advice' } ).click();

	await expect( page.getByRole( 'heading', { name: 'Ratings and advice' } ) ).toBeVisible();
	for ( const name of [ 'rating_overall', 'rating_learning', 'rating_mentorship', 'rating_culture' ] ) {
		await page.locator( `input[name="${ name }"][value="5"]` ).check( { force: true } );
	}
	await page.getByRole( 'button', { name: 'Next: review' } ).click();

	await expect( page.getByRole( 'heading', { name: 'Review and submit' } ) ).toBeVisible();
	await page.getByLabel( 'Proof (optional)' ).setInputFiles( { name: 'offer-letter.png', mimeType: 'image/png', buffer: PNG } );
	await expect( page.locator( '[data-if-proof-list] li' ) ).toHaveCount( 1 );
	await page.getByRole( 'checkbox' ).check();
	await page.getByRole( 'button', { name: 'Submit for review' } ).click();
	await expect( page.getByRole( 'heading', { name: 'Submitted for review' } ) ).toBeVisible();

	return `Summer Research Fellowship at ${ organisation }`;
}

/**
 * Sign in to wp-admin as the local or CI site's admin (wp-env and Playground both use admin/password).
 *
 * @param {import('@playwright/test').Page} page
 */
export async function logInAdmin( page ) {
	await page.goto( '/wp-login.php' );
	await page.locator( '#user_login' ).fill( 'admin' );
	await page.locator( '#user_pass' ).fill( 'password' );
	await page.locator( '#wp-submit' ).click();
	await expect( page ).toHaveURL( /wp-admin/ );
}

/**
 * A date relative to today as YYYY-MM-DD.
 *
 * @param {number} days Days from today.
 * @return {string}
 */
export function day( days ) {
	return new Date( Date.now() + days * 86_400_000 ).toISOString().slice( 0, 10 );
}

/**
 * Create a season through wp-admin and set its status.
 *
 * @param {import('@playwright/test').Page} admin Signed-in admin.
 * @param {string} name Season name, unique per run.
 * @param {{status?: string, startDays?: number, bronze?: number}} options Status (default active), start in days from today, and the Bronze threshold.
 * @return {Promise<string>} The season's ID.
 */
export async function createSeason( admin, name, { status = 'active', startDays = -10, bronze = 5 } = {} ) {
	await admin.goto( '/wp-admin/admin.php?page=internfeel-ambassadors&tab=seasons' );
	await admin.getByLabel( 'Name', { exact: true } ).fill( name );
	await admin.getByLabel( 'Applications open', { exact: true } ).fill( day( startDays - 30 ) );
	await admin.getByLabel( 'Applications close', { exact: true } ).fill( day( startDays - 1 ) );
	await admin.getByLabel( 'Season starts', { exact: true } ).fill( day( startDays ) );
	await admin.getByLabel( 'Season ends', { exact: true } ).fill( day( startDays + 70 ) );
	await admin.getByLabel( 'Review ends', { exact: true } ).fill( day( startDays + 84 ) );
	await admin.getByLabel( 'Bronze threshold' ).fill( String( bronze ) );
	// Keyboard, not a click: on phone-sized wp-admin the stacked form table can sit over the button.
	await admin.getByRole( 'button', { name: 'Create season' } ).press( 'Enter' );
	await expect( admin.locator( '.notice-success' ) ).toContainText( 'Season created' );

	const link = admin.getByRole( 'link', { name, exact: true } );
	const id = new URL( await link.getAttribute( 'href' ) ).searchParams.get( 'season' );
	await setSeasonStatus( admin, id, status );

	return id;
}

/**
 * Change a season's status on its edit screen.
 *
 * @param {import('@playwright/test').Page} admin  Signed-in admin.
 * @param {string}                          id     Season ID.
 * @param {string}                          status New status.
 */
export async function setSeasonStatus( admin, id, status ) {
	await admin.goto( `/wp-admin/admin.php?page=internfeel-ambassadors&tab=seasons&season=${ id }` );
	await admin.getByLabel( 'New status' ).selectOption( status );
	await admin.getByLabel( 'I’m sure' ).check();
	await admin.getByRole( 'button', { name: 'Change status' } ).press( 'Enter' );
	await expect( admin.locator( '.notice-success' ) ).toContainText( 'Season is now' );
}
