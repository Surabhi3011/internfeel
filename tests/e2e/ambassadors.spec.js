import { test, expect } from '@playwright/test';
import { createSeason, logInAdmin, setSeasonStatus, rejectCookies, signUpStudent, submitExperience } from './helpers.js';

// Campus Ambassador Program (docs/ambassador-program-spec.md). Phase 1: an admin runs a season and
// adds an ambassador; a friend opens the ambassador's link, signs up and submits; the review queue
// names the ambassador.

test.describe.configure( { mode: 'serial', timeout: 600_000 } );

test( 'an ambassador link credits the experience a friend submits', async ( { browser }, testInfo ) => {
	const run = `${ testInfo.project.name }-${ Date.now() }`;

	const ambassador = await ( await browser.newContext( { permissions: [ 'clipboard-read', 'clipboard-write' ] } ) ).newPage();
	const admin = await ( await browser.newContext() ).newPage();
	const friend = await ( await browser.newContext() ).newPage();
	for ( const page of [ ambassador, admin, friend ] ) {
		await rejectCookies( page );
	}

	const { email } = await signUpStudent( ambassador, `amb-${ run }` );

	await logInAdmin( admin );
	// Bronze at 1 approved experience, so one referral reaches a tier.
	const seasonId = await createSeason( admin, `Season ${ run }`, { bronze: 1 } );

	await admin.goto( `/wp-admin/admin.php?page=internfeel-ambassadors&tab=ambassadors&season=${ seasonId }` );
	await admin.getByLabel( 'Student’s email' ).fill( email );
	await admin.getByRole( 'button', { name: 'Add to this season' } ).press( 'Enter' );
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

	// The ambassador sees the referral as a status only: no title, organisation or author.
	await ambassador.goto( '/ambassadors/dashboard/' );
	const referrals = ambassador.locator( 'section', { has: ambassador.getByRole( 'heading', { name: 'Experiences you referred' } ) } );
	await expect( referrals.locator( 'tbody tr' ) ).toHaveCount( 1 );
	await expect( referrals.locator( 'tbody tr' ) ).toContainText( 'Pending' );
	await expect( ambassador.locator( 'main' ) ).not.toContainText( title );
	await expect( ambassador.locator( 'main' ) ).not.toContainText( `Contoso ${ run }` );

	// Credit comes when the experience is both published and verified.
	const item = admin.locator( '.if-review__item', { hasText: title } );
	await item.getByRole( 'button', { name: 'Approve and publish' } ).press( 'Enter' );
	await expect( admin.locator( '.notice-success' ) ).toContainText( 'Published' );
	await admin.goto( '/wp-admin/admin.php?page=internfeel-review&tab=proofs' );
	await admin.locator( '.if-review__item', { hasText: title } ).getByRole( 'button', { name: 'Verify proof' } ).press( 'Enter' );
	await expect( admin.locator( '.notice-success' ) ).toContainText( 'Proof verified' );

	// The click, the sign-up and the approval show on the Ambassadors tab, with a Bronze certificate.
	await admin.goto( `/wp-admin/admin.php?page=internfeel-ambassadors&tab=ambassadors&season=${ seasonId }` );
	const row = admin.locator( 'tbody tr', { hasText: code } );
	await expect( row.locator( 'td' ).nth( 3 ) ).toHaveText( 'Bronze' );
	await expect( row.locator( 'td' ).nth( 4 ) ).toHaveText( '1' );
	await expect( row.locator( 'td' ).nth( 5 ) ).toHaveText( '1' );
	await expect( row.locator( 'td' ).nth( 6 ) ).toHaveText( '1' );
	const certificate = ( await row.locator( 'td' ).nth( 11 ).locator( 'code' ).textContent() ).trim();
	expect( certificate ).toMatch( /^IF-AMB-S\d+-[A-Z2-9]{8}$/ );

	// Anyone can check it; it names the tier and season, and nothing about the referrals.
	await friend.goto( `/verify/${ certificate }/` );
	await expect( friend.locator( '.if-status--verified' ) ).toHaveText( 'Valid' );
	await expect( friend.locator( '.if-verify__facts' ) ).toContainText( `Bronze Ambassador, InternFeel Campus Ambassador Program, Season ${ run }` );
	await expect( friend.locator( '.if-verify__facts' ) ).not.toContainText( title );

	// The dashboard shows the progress, the approved referral and the certificate; the link copies.
	await ambassador.goto( '/ambassadors/dashboard/' );
	await expect( ambassador.locator( '.if-amb-dash__big' ) ).toHaveText( '1 of 15 to Silver' );
	await expect( referrals.locator( 'tbody tr' ) ).toContainText( 'Approved' );
	await expect( ambassador.locator( '.if-amb-dash__certs' ) ).toContainText( certificate );
	await expect( ambassador.getByRole( 'link', { name: 'Download QR code' } ) ).toHaveAttribute( 'href', /^data:image\/png;base64,/ );
	await ambassador.getByRole( 'button', { name: 'Copy link' } ).click();
	await expect( ambassador.locator( '[data-if-copy-status]' ) ).toHaveText( 'Copied to your clipboard.' );
	expect( await ambassador.evaluate( () => navigator.clipboard.readText() ) ).toMatch( new RegExp( `/r/a/${ code }/$` ) );
	await expect( ambassador.getByLabel( 'WhatsApp group (post once)' ) ).toHaveValue( new RegExp( `/r/a/${ code }/` ) );

	// The ambassador's badge links to that page.
	await ambassador.goto( '/dashboard/' );
	await expect( ambassador.locator( '.if-amb-badge' ) ).toHaveText( `Verified Ambassador – Season ${ run }` );
	await expect( ambassador.locator( '.if-amb-badge' ) ).toHaveAttribute( 'href', new RegExp( `/verify/${ certificate }/$` ) );
	// The public leaderboard lists the ambassador, until they opt out.
	const slug = `season-${ run }`.toLowerCase();
	await friend.goto( `/ambassadors/leaderboard/?season=${ slug }` );
	await expect( friend.locator( '.if-amb-board' ) ).toContainText( 'Priya Sharma' );
	await ambassador.goto( '/ambassadors/dashboard/#if-amb-settings' );
	await ambassador.getByLabel( /Keep me off the public leaderboard/ ).check();
	await ambassador.getByRole( 'button', { name: 'Save settings' } ).click();
	await expect( ambassador.getByText( 'Settings saved.' ) ).toBeVisible( { timeout: 60_000 } );
	await friend.goto( `/ambassadors/leaderboard/?season=${ slug }` );
	await expect( friend.locator( 'main' ) ).not.toContainText( 'Priya Sharma' );

	// Moving the season to Review proposes the national top 3 for an internship offer, within the cap.
	await setSeasonStatus( admin, seasonId, 'review' );
	await admin.goto( `/wp-admin/admin.php?page=internfeel-ambassadors&tab=rewards&season=${ seasonId }` );
	await expect( admin.locator( '.if-amb-card', { hasText: 'Internship offers used' } ) ).toContainText( '0 / 3' );
	const offer = admin.locator( 'tbody tr', { hasText: 'InternFeel internship offer' } );
	await offer.getByRole( 'button', { name: 'Fulfilled' } ).press( 'Enter' );
	await expect( admin.locator( '.notice-success' ) ).toContainText( 'Marked fulfilled' );
	await expect( admin.locator( '.if-amb-card', { hasText: 'Internship offers used' } ) ).toContainText( '1 / 3' );
	await setSeasonStatus( admin, seasonId, 'closed' );
} );

test( 'a student applies, confirms their email and is approved', async ( { browser }, testInfo ) => {
	const run = `${ testInfo.project.name }-${ Date.now() }`;
	const name = `Apply ${ run }`;

	const admin = await ( await browser.newContext() ).newPage();
	const student = await ( await browser.newContext() ).newPage();
	for ( const page of [ admin, student ] ) {
		await rejectCookies( page );
	}

	// The newest season taking applications is the one the program pages show.
	await logInAdmin( admin );
	const seasonId = await createSeason( admin, name, { status: 'applications_open', startDays: 400 } );

	await student.goto( '/ambassadors/' );
	await expect( student.getByRole( 'heading', { level: 1 } ) ).toHaveText( 'Become an InternFeel Campus Ambassador' );
	await expect( student.locator( '.if-amb__status' ) ).toContainText( 'Applications open' );
	await expect( student.getByRole( 'link', { name: `Apply for ${ name }` } ) ).toBeVisible();

	// Signed out: asked to log in or sign up first.
	await student.goto( '/ambassadors/apply/' );
	await expect( student.getByRole( 'heading', { name: 'Log in to apply' } ) ).toBeVisible();

	await signUpStudent( student, `applicant-${ run }` );
	await student.goto( '/ambassadors/apply/' );
	await expect( student.getByRole( 'heading', { name: 'Confirm your email' } ) ).toBeVisible();
	// Local environments follow the confirmation link at once instead of emailing it.
	await student.getByRole( 'button', { name: 'Send the link' } ).click();
	await expect( student.getByRole( 'status' ).filter( { hasText: 'Email confirmed.' } ) ).toBeVisible( { timeout: 60_000 } );

	const form = student.locator( 'form', { has: student.getByRole( 'button', { name: 'Send my application' } ) } );
	await expect( form.getByLabel( 'Full name' ) ).toHaveValue( 'Priya Sharma' );
	await form.getByLabel( 'WhatsApp number' ).fill( '98765 43210' );
	await form.getByLabel( 'College', { exact: true } ).fill( `Northwind College ${ run }` );
	await form.getByLabel( 'City' ).fill( 'Pune' );
	await form.getByLabel( 'Course or degree' ).fill( 'BBA' );
	await form.getByLabel( 'Current year of study' ).selectOption( '2' );
	await form.getByLabel( 'Expected graduation year' ).selectOption( { index: 2 } );
	await form.getByLabel( 'LinkedIn profile' ).fill( 'https://www.linkedin.com/in/example' );
	await form.getByText( 'Yes', { exact: true } ).click();
	await form.getByLabel( /How many students/ ).selectOption( '31-60' );
	await form.getByLabel( /Why do you want/ ).fill( 'Juniors in my college pick internships blind, and I want to change that for them.' );
	await form.getByLabel( /How will you reach/ ).fill( 'Class groups and the entrepreneurship cell.' );
	await form.getByLabel( /I have read the/ ).check();
	await form.getByRole( 'button', { name: 'Send my application' } ).click();
	await expect( student.getByRole( 'heading', { name: 'We got your application' } ) ).toBeVisible( { timeout: 60_000 } );

	// The admin reviews it; the college typed under Other waits on the Colleges tab.
	await admin.goto( `/wp-admin/admin.php?page=internfeel-ambassadors&tab=applications&season=${ seasonId }` );
	await admin.getByRole( 'link', { name: 'Priya Sharma' } ).last().click();
	await expect( admin.getByText( 'Class groups and the entrepreneurship cell.' ) ).toBeVisible();
	await admin.getByRole( 'button', { name: 'Approve', exact: true } ).click();
	await expect( admin.locator( '.notice-success' ) ).toContainText( 'approved' );
	await admin.goto( '/wp-admin/admin.php?page=internfeel-ambassadors&tab=colleges' );
	await expect( admin.getByText( `Northwind College ${ run }, Pune` ) ).toBeVisible();

	await student.goto( '/ambassadors/apply/' );
	await expect( student.getByRole( 'heading', { name: 'You’re an InternFeel Campus Ambassador' } ) ).toBeVisible();

	// Close the season so later runs see their own.
	await setSeasonStatus( admin, seasonId, 'closed' );
} );
