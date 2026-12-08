/**
 * Ambassador dashboard: copy buttons (plain ES module, no build step).
 *
 * A button with data-if-copy-from="#id" copies that field's value and announces it in [data-if-copy-status]
 * (or on the button itself) for screen readers.
 */

const status = document.querySelector( '[data-if-copy-status]' );

/**
 * Copy text, falling back to selecting the field for older mobile browsers.
 *
 * @param {HTMLInputElement|HTMLTextAreaElement} field
 * @return {Promise<boolean>}
 */
async function copy( field ) {
	try {
		await navigator.clipboard.writeText( field.value );
		return true;
	} catch {
		if ( 'hidden' === field.type ) {
			return false;
		}
		field.focus();
		field.select();
		return document.execCommand( 'copy' );
	}
}

document.querySelectorAll( '[data-if-copy-from]' ).forEach( ( button ) => {
	const label = button.textContent;

	button.addEventListener( 'click', async () => {
		const field = document.querySelector( button.dataset.ifCopyFrom );
		if ( ! field ) {
			return;
		}
		const done = await copy( field );
		button.textContent = done ? 'Copied' : 'Select and copy';
		if ( status ) {
			status.textContent = done ? 'Copied to your clipboard.' : 'Your browser blocked copying. Select the text and copy it.';
		}
		window.setTimeout( () => {
			button.textContent = label;
		}, 2000 );
	} );
} );
