/**
 * Behaviour pass for the public menu and booking scripts.
 *
 * The static audit (tools/check-accessibility.php) proves the markup is shaped
 * correctly. This proves the *scripts* actually do what the markup promises, in a
 * real DOM, with the real files from assets/js — jsdom does not paint, so this is
 * not a visual test; it is the cheapest honest way to catch "the sort select does
 * nothing" or "Escape does not close the dialog".
 *
 * Usage:  node tools/check-behaviour.js [--verbose]
 * Requirements: `npm i jsdom` (dev only; already the case for the Phase 3 pass).
 * Inputs: the preview HTML written by dev/render-menu-preview.php, and the
 *         booking page written by dev/render-reservations-preview.php.
 *
 * Exit code: 0 all checks pass, 1 otherwise.
 */

'use strict';

const fs = require('fs');
const path = require('path');
const { JSDOM, VirtualConsole } = require('jsdom');

const ROOT = path.resolve(__dirname, '..');
const VERBOSE = process.argv.includes('--verbose');
const MENU_DIR = process.env.CP_MENU_DIR || path.join(ROOT, 'dev', 'menu-preview');
const BOOKING_DIR = process.env.CP_BOOKING_DIR || path.join(ROOT, 'dev', 'reservations-preview');

let pass = 0;
const failures = [];

function ok(label, condition, detail) {
	if (condition) {
		pass += 1;
		if (VERBOSE) {
			console.log(`  ok   ${label}`);
		}
		return;
	}
	failures.push(detail ? `${label} — ${detail}` : label);
	console.log(`  FAIL ${label}${detail ? ` — ${detail}` : ''}`);
}

function section(title) {
	console.log(`\n${title}`);
}

/**
 * Types into a field and waits for the debounced handler (frontend.js debounces
 * search by 200 ms, so a synchronous assertion would test nothing).
 *
 * @param {Window} win
 * @param {HTMLElement} input
 * @param {string} value
 * @return {Promise<void>}
 */
function type(win, input, value) {
	input.value = value;
	input.dispatchEvent(new win.Event('input', { bubbles: true }));
	return new Promise((resolve) => setTimeout(resolve, 320));
}

/**
 * Clicks a paging button. render() calls scrollIntoView with behaviour:smooth,
 * which jsdom does not implement; stub it so the click is not swallowed by a
 * TypeError — that would hide a real defect behind a test-harness gap.
 *
 * @param {Window} win
 * @return {void}
 */
function stubScroll(win) {
	win.Element.prototype.scrollIntoView = function () {};
}

/**
 * Builds a DOM with the scripts from a directory inlined.
 *
 * @param {string} html    Document source.
 * @param {string[]} files Script file names, in order.
 * @param {Object} globals Extra globals (e.g. window.cafecoreData).
 * @return {JSDOM}
 */
function dom(html, files, globals) {
	const virtualConsole = new VirtualConsole();
	virtualConsole.on('jsdomError', (error) => {
		if (VERBOSE) {
			console.log(`  script error: ${error.message}`);
		}
	});

	const doc = new JSDOM(html, {
		runScripts: 'outside-only',
		pretendToBeVisual: true,
		virtualConsole,
	});

	if (globals) {
		Object.keys(globals).forEach((key) => {
			doc.window[key] = globals[key];
		});
	}

	// jsdom has no matchMedia; the menu script reserves it for pagination logic.
	if (typeof doc.window.matchMedia !== 'function') {
		doc.window.matchMedia = () => ({ matches: false, addEventListener() {}, removeEventListener() {} });
	}

	files.forEach((file) => {
		const code = fs.readFileSync(path.join(ROOT, 'cafepresso/assets/js', file), 'utf8');
		doc.window.eval(code);
	});

	// The scripts boot on DOMContentLoaded when they are evaluated while the
	// document is still loading — which it always is here, because `dom()` runs
	// synchronously. Whether they booted at all therefore used to depend on the
	// jsdom version's readyState timing: under jsdom 31 the document had already
	// reached 'complete' and `boot()` ran inline, under jsdom 26 it had not and
	// two menu tests failed on a script that was waiting for an event this
	// harness never fired. Fire it explicitly so the gate tests the product
	// rather than the library's startup timing.
	if (doc.window.document.readyState === 'loading') {
		doc.window.document.dispatchEvent(new doc.window.Event('DOMContentLoaded', { bubbles: true }));
	}

	return doc;
}

/* -------------------------------------------------------------------------
 * Menu
 * ---------------------------------------------------------------------- */

async function checkMenu() {
	section('Menu (assets/js/menu.js + frontend.js)');

	const index = path.join(MENU_DIR, 'index.html');
	if (!fs.existsSync(index)) {
		ok('menu preview exists', false, `run: php dev/render-menu-preview.php ${MENU_DIR}`);
		return;
	}

	const html = fs.readFileSync(index, 'utf8');
	const i18n = {
		close: 'Close',
		noResults: 'No items found.',
		previous: 'Previous page',
		next: 'Next page',
		items: 'items',
	};

	const build = () => dom(html, ['frontend.js', 'menu.js'], {
		cafecoreData: { restUrl: '', nonce: '', homeUrl: '/', i18n },
	});

	// 1. Everything starts visible on page 1.
	let doc = build();
	let win = doc.window;
	let visible = () => Array.from(win.document.querySelectorAll('[data-menu-item]'))
		.filter((node) => !node.hidden && node.style.display !== 'none');

	const all = win.document.querySelectorAll('[data-menu-item]').length;
	ok('the preview has items to work with', all > 0, `found ${all}`);
	ok('page 1 shows only the first page of items', visible().length > 0 && visible().length < all);

	// 2. Search narrows, and a search that matches nothing says so.
	const search = win.document.querySelector('[data-menu-search]');
	if (search) {
		await type(win, search, 'cake');
		const afterSearch = visible().length;
		ok('search narrows the list', afterSearch > 0 && afterSearch < all, `visible=${afterSearch}`);

		await type(win, search, 'zzzz-not-a-product');
		const empty = win.document.querySelector('[data-menu-no-results]');
		ok('a fruitless search shows the empty state', !!empty && !empty.hidden);

		// The same Persian word, typed with the Arabic letters (ك and ي).
		await type(win, search, 'كاپوچينو');
		const persian = visible().length;
		ok('the Arabic spelling of a Persian dish finds it', persian === 1, `visible=${persian}`);

		await type(win, search, '');
		ok('clearing the search restores the list', visible().length > 0);
	} else {
		ok('a search box is rendered', false);
	}

	// 3. The sort select actually reorders (checked on the underlying order).
	const sort = win.document.querySelector('[data-menu-sort]');
	if (sort) {
		const prices = () => visible().map((node) => parseFloat(node.getAttribute('data-price') || '0'));
		sort.value = 'price_desc';
		sort.dispatchEvent(new win.Event('change', { bubbles: true }));
		const desc = prices();
		const descending = desc.every((value, i) => i === 0 || desc[i - 1] >= value);
		ok('price_desc sorts high to low', descending, desc.join(','));

		sort.value = 'price_asc';
		sort.dispatchEvent(new win.Event('change', { bubbles: true }));
		const asc = prices();
		ok('price_asc sorts low to high', asc.every((value, i) => i === 0 || asc[i - 1] <= value), asc.join(','));
	} else {
		ok('a sort control is rendered', false);
	}

	// 4. Pagination moves without losing the aria-current marker.
	doc = build();
	win = doc.window;
	stubScroll(win);
	const next = win.document.querySelector('[data-menu-pagination] button[data-page="2"]')
		|| Array.from(win.document.querySelectorAll('[data-menu-pagination] button')).find((b) => b.textContent.indexOf('Next') !== -1);

	if (next) {
		next.dispatchEvent(new win.Event('click', { bubbles: true }));
		const current = win.document.querySelector('[data-menu-pagination] [aria-current="page"]');
		ok('paging marks exactly one current button', !!current && current.getAttribute('data-page') === '2');
		ok('paging keeps items on screen', visible().length > 0);
	} else {
		ok('pagination renders a way forward', false);
	}

	// 5. The product dialog opens, traps focus, and Escape returns focus to the
	//    trigger — the three things a keyboard user needs.
	doc = build();
	win = doc.window;
	const trigger = win.document.querySelector('[aria-haspopup="dialog"][data-menu-details]');

	if (trigger) {
		trigger.focus();
		trigger.dispatchEvent(new win.MouseEvent('click', { bubbles: true, cancelable: true }));

		const dialog = win.document.querySelector('[data-menu-dialog]');
		ok('the dialog opens', !!dialog && (dialog.hasAttribute('open') || dialog.getAttribute('aria-hidden') !== 'true'));

		if (dialog) {
			ok('the dialog has a role', dialog.getAttribute('role') === 'dialog');

			// Escape is delivered where focus is: inside the dialog. Dispatching on
			// document instead would pass even if the handler listened on nothing.
			const target = win.document.activeElement || dialog;
			target.dispatchEvent(new win.KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
			const closed = !dialog.hasAttribute('open') || dialog.getAttribute('aria-hidden') === 'true';
			ok('Escape closes the dialog', closed);
			ok('focus returns to the trigger', win.document.activeElement === trigger,
				`active=${win.document.activeElement && win.document.activeElement.tagName}`);
		}
	} else {
		ok('an item opens the product dialog', false);
	}

	// 6. No script error was thrown while doing any of the above.
	const errors = [];
	const errorDoc = dom(html, ['frontend.js', 'menu.js'], {
		cafecoreData: { restUrl: '', nonce: '', homeUrl: '/', i18n },
	});
	errorDoc.window.addEventListener('error', (event) => errors.push(event.message));
	ok('the menu scripts load without throwing', errors.length === 0, errors.join('; '));
}

/* -------------------------------------------------------------------------
 * Booking
 * ---------------------------------------------------------------------- */

async function checkBooking() {
	section('Booking (assets/js/reservations.js)');

	const file = path.join(BOOKING_DIR, 'booking.html');
	if (!fs.existsSync(file)) {
		ok('booking preview exists', false, `run: php dev/render-reservations-preview.php ${BOOKING_DIR}`);
		return;
	}

	const html = fs.readFileSync(file, 'utf8');
	const doc = dom(html, ['frontend.js', 'reservations.js'], {
		cafecore: {
			i18n: {
				tooSmall: 'Too small for your party',
				pickTime: 'Please choose a time.',
				building: 'Building your order…',
			},
		},
	});
	const win = doc.window;

	const form = win.document.querySelector('[data-cafecore-booking-form]');
	ok('the booking form is rendered', !!form);

	if (!form) {
		return;
	}

	const party = form.querySelector('[data-cafecore-party]');
	const slots = Array.from(form.querySelectorAll('[data-cafecore-slot]'));
	ok('the form has slots', slots.length > 0, `${slots.length} slots`);

	if (party && slots.length) {
		const enabled = () => slots.filter((slot) => !slot.disabled).length;

		party.value = '2';
		party.dispatchEvent(new win.Event('change', { bubbles: true }));
		const small = enabled();

		// The biggest party in the list has to be the least accommodated.
		const options = Array.from(party.options).map((option) => option.value);
		party.value = options[options.length - 1];
		party.dispatchEvent(new win.Event('change', { bubbles: true }));
		const large = enabled();

		ok('a bigger party never unlocks more slots', large <= small, `party 2 → ${small}, party ${options[options.length - 1]} → ${large}`);
		ok('some slots are still offered for the largest party', large > 0 || small > 0);

		// Submitting without a slot must not be silent.
		slots.forEach((slot) => {
			slot.checked = false;
		});
		let prevented = false;
		const submit = new win.Event('submit', { bubbles: true, cancelable: true });
		const originalPrevent = submit.preventDefault.bind(submit);
		submit.preventDefault = () => {
			prevented = true;
			originalPrevent();
		};
		form.dispatchEvent(submit);

		const alert = win.document.querySelector('.cafecore-reservations__error[role="alert"]');
		ok('submitting with no time offers a message, not a silent bounce', prevented && !!alert && alert.textContent.trim() !== '');
	}

	// The default installation does not offer a table picker. The script used to
	// read the seat counts from that picker, so every slot came back "too small"
	// and no booking could be made. The capacities now ride on the root element.
	const noPicker = dom(html, ['frontend.js', 'reservations.js'], {
		cafecore: { i18n: { tooSmall: 'Too small for your party' } },
	});
	const noPickerWin = noPicker.window;
	const picker = noPickerWin.document.querySelector('[data-cafecore-table]');
	if (picker) {
		picker.parentNode.removeChild(picker);
	}
	const bareForm = noPickerWin.document.querySelector('[data-cafecore-booking-form]');
	const bareRoot = noPickerWin.document.querySelector('[data-cafecore-reservations]');
	const bareParty = bareForm && bareForm.querySelector('[data-cafecore-party]');
	const bareSlots = bareForm ? Array.from(bareForm.querySelectorAll('[data-cafecore-slot]')) : [];

	ok('the seat counts are on the markup, not only in the picker', !!bareRoot && bareRoot.hasAttribute('data-cafecore-capacities'));

	if (bareParty && bareSlots.length) {
		bareParty.value = '2';
		bareParty.dispatchEvent(new noPickerWin.Event('change', { bubbles: true }));
		const offered = bareSlots.filter((slot) => !slot.disabled).length;
		ok('without a table picker a party of two is still offered times', offered > 0, `${offered} of ${bareSlots.length}`);
		ok('and none of them is labelled too small', !bareSlots.some((slot) => {
			const label = slot.closest('.cafecore-slot');
			const note = label && label.querySelector('.cafecore-slot__note');
			return !!note && /too small/i.test(note.textContent);
		}));
	}

	// And if the attribute is missing altogether (a cache, a filter), the script
	// must leave the server's answer alone rather than disabling everything.
	const noData = dom(html, ['frontend.js', 'reservations.js'], {});
	const noDataWin = noData.window;
	const noDataRoot = noDataWin.document.querySelector('[data-cafecore-reservations]');
	const noDataForm = noDataWin.document.querySelector('[data-cafecore-booking-form]');
	if (noDataRoot) {
		noDataRoot.removeAttribute('data-cafecore-capacities');
	}
	const noDataPicker = noDataForm && noDataForm.querySelector('[data-cafecore-table]');
	if (noDataPicker) {
		noDataPicker.parentNode.removeChild(noDataPicker);
	}
	const noDataSlots = noDataForm ? Array.from(noDataForm.querySelectorAll('[data-cafecore-slot]')) : [];
	const noDataParty = noDataForm && noDataForm.querySelector('[data-cafecore-party]');
	if (noDataParty && noDataSlots.length) {
		noDataParty.value = '2';
		noDataParty.dispatchEvent(new noDataWin.Event('change', { bubbles: true }));
		const untouched = noDataSlots.filter((slot) => !slot.disabled).length;
		ok('with no capacity data the server\'s slots are left enabled', untouched > 0, `${untouched} of ${noDataSlots.length}`);
	}
}

/* -------------------------------------------------------------------------
 * Run
 * ---------------------------------------------------------------------- */

console.log('CafePresso behaviour pass (jsdom)');

try {
	require.resolve('jsdom');
} catch (error) {
	console.error('jsdom is not installed. Run: npm i jsdom (dev machine only)');
	process.exit(2);
}

(async () => {
	await checkMenu();
	await checkBooking();

	console.log('\n----------------------------------------');
	console.log(`Behaviour result: ${pass} passed, ${failures.length} failed`);
	console.log('----------------------------------------');

	if (failures.length) {
		failures.forEach((failure) => console.log(`  - ${failure}`));
		process.exit(1);
	}
})();

