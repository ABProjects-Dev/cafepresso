/**
 * CafePress – navigation behaviour.
 *
 * Progressive enhancement: the mobile menu is a normal list of links; this
 * script only adds the toggle, Escape handling and focus return.
 */
(function () {
	'use strict';

	var i18n = (window.cafepressTheme && window.cafepressTheme.i18n) || {};
	var toggle = document.querySelector('.cp-nav-toggle');
	var nav = document.getElementById('cp-primary-nav');

	if (!toggle || !nav) {
		return;
	}

	/**
	 * Opens or closes the mobile drawer.
	 *
	 * @param {boolean} open Desired state.
	 */
	function setOpen(open) {
		nav.classList.toggle('is-open', open);
		toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
		toggle.setAttribute('aria-label', open ? (i18n.closeMenu || 'Close menu') : (i18n.openMenu || 'Open menu'));
	}

	toggle.addEventListener('click', function () {
		setOpen(toggle.getAttribute('aria-expanded') !== 'true');
	});

	document.addEventListener('keydown', function (event) {
		if (event.key === 'Escape' && toggle.getAttribute('aria-expanded') === 'true') {
			setOpen(false);
			toggle.focus();
		}
	});

	// Close after following an in-page link on mobile.
	nav.addEventListener('click', function (event) {
		if (event.target.tagName === 'A' && window.matchMedia('(max-width: 899px)').matches) {
			setOpen(false);
		}
	});

	// Reset state when resizing up to the desktop layout.
	window.matchMedia('(min-width: 900px)').addEventListener('change', function (event) {
		if (event.matches) {
			setOpen(false);
		}
	});
})();
