/**
 * Bloom Intake Form — show "Funding type" only when "Funding status" is "Approved".
 *
 * [ORIGINAL] The plugin enqueued a bloom-intake.js that did not exist (404 on every page) plus
 * jQuery 1.12.4 from a CDN; the TODO "funding type should only show when status = Approved"
 * was never built.
 *
 * Shariful [FIX #30] — progressive enhancement, no dependencies:
 * - Without JS the field stays visible with a hint, and the server ignores it unless the status
 *   is Approved, so the form always works.
 * - With JS the field is hidden (`hidden` = removed from view, Tab order and screen readers) and
 *   disabled (so it isn't submitted) until "Approved" is chosen; then it is required.
 * - The server re-checks everything (bloom_intake_handle_form / bloom_intake_validate).
 */
( function () {
	'use strict';

	function init( form ) {
		var status = form.querySelector( '#bloom-intake-funding_status' );
		var wrapper = form.querySelector( '[data-bloom-show-when]' );
		if ( ! status || ! wrapper ) {
			return;
		}
		var type = wrapper.querySelector( 'select' );
		var showWhen = wrapper.getAttribute( 'data-bloom-show-when' );

		// The "only needed if Approved" hint is for the no-JS version only.
		var hint = wrapper.querySelector( '.bloom-nojs-hint' );
		if ( hint ) {
			hint.remove();
		}

		// Tell assistive technology which field the status controls.
		status.setAttribute( 'aria-controls', wrapper.id );

		function update() {
			var show = status.value === showWhen;
			wrapper.hidden = ! show;
			type.disabled = ! show;
			type.required = show;
		}

		status.addEventListener( 'change', update );
		update();
	}

	function start() {
		document.querySelectorAll( 'form.bloom-form' ).forEach( init );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
