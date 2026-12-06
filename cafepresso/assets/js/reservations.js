/**
 * CafePresso – reservation form.
 *
 * The server renders the slots with the party size it was asked for. When the
 * guest changes the party size we re-filter the *already rendered* slots against
 * the table ids each slot carries, so no request is made and the markup can never
 * disagree with the capacity data it was built from. A slot that cannot seat the
 * party is disabled with a reason instead of vanishing — a disappearing option
 * reads as a broken page.
 *
 * Nothing here validates the booking itself: that is the server's job, on submit,
 * against fresh rows.
 */
(function () {
	'use strict';

	var root = document.querySelector('[data-cafecore-reservations]');

	if (!root) {
		return;
	}

	var form = root.querySelector('[data-cafecore-booking-form]');

	if (!form) {
		return;
	}

	var partySelect = form.querySelector('[data-cafecore-party]');
	var tableSelect = form.querySelector('[data-cafecore-table]');
	var slots = Array.prototype.slice.call(form.querySelectorAll('[data-cafecore-slot]'));
	var i18n = (window.cafecore && window.cafecore.i18n) || {};

	if (!slots.length) {
		return;
	}

	/**
	 * Capacity of each table, id → seats.
	 *
	 * The markup carries this as JSON on the root element: the table picker is
	 * only rendered when the owner lets guests choose a table, and reading the
	 * capacities from it left every slot "too small" on every other site. The
	 * picker remains the fallback for markup a filter or a theme rewrote.
	 *
	 * @return {Object} id → seats.
	 */
	function tableCapacities() {
		var map = {};
		var raw = root.getAttribute('data-cafecore-capacities');

		if (raw) {
			try {
				var parsed = JSON.parse(raw);

				Object.keys(parsed).forEach(function (id) {
					map[String(id)] = parseInt(parsed[id], 10) || 0;
				});

				return map;
			} catch (error) {
				// Not JSON (a cache or a minifier mangled it): fall back to the picker.
			}
		}

		if (!tableSelect) {
			return map;
		}

		Array.prototype.forEach.call(tableSelect.options, function (option) {
			map[option.value] = parseInt(option.getAttribute('data-capacity') || '0', 10);
		});

		return map;
	}

	var capacities = tableCapacities();

	/**
	 * Whether a slot can seat the party in at least one free table.
	 *
	 * @param {Element} input    Slot radio.
	 * @param {number}  party    Guests.
	 * @param {string}  chosenId Selected table id, '0' for any.
	 * @return {boolean}
	 */
	function slotFits(input, party, chosenId) {
		var ids = (input.getAttribute('data-tables') || '').split(',').filter(Boolean);

		if (!ids.length) {
			// No tables configured: the server's seats-per-slot answer stands.
			return parseInt(input.getAttribute('data-left') || '0', 10) !== 0;
		}

		if (!party) {
			return true;
		}

		var candidates = chosenId && chosenId !== '0' ? ids.filter(function (id) {
			return id === chosenId;
		}) : ids;

		return candidates.some(function (id) {
			var seats = capacities[id];

			// An id the markup did not describe is not evidence that the slot is
			// too small: leave it as the server rendered it and let the server
			// decide on submit.
			return typeof seats !== 'number' || seats >= party;
		});
	}

	/**
	 * Re-evaluates every slot against the current party size and table choice.
	 */
	function refresh() {
		var party = parseInt(partySelect && partySelect.value, 10) || 0;
		var chosen = tableSelect && tableSelect.value ? tableSelect.value : '0';

		slots.forEach(function (input) {
			var label = input.closest('.cafecore-slot');
			var locked = input.getAttribute('data-server-disabled') === '1';

			if (locked) {
				return;
			}

			var fits = slotFits(input, party, chosen);

			input.disabled = !fits;

			if (label) {
				label.classList.toggle('cafecore-slot--full', !fits);

				var note = label.querySelector('.cafecore-slot__note');

				if (!fits && note) {
					note.textContent = i18n.tooSmall || 'Too small';
				}
			}

			if (!fits && input.checked) {
				input.checked = false;
			}
		});
	}

	// Slots the server already marked full must never be re-enabled by a smaller
	// party size — the reason they are full is not the party.
	slots.forEach(function (input) {
		if (input.disabled) {
			input.setAttribute('data-server-disabled', '1');
		}
	});

	form.addEventListener('change', function (event) {
		if (event.target === partySelect || event.target === tableSelect) {
			refresh();
		}
	});

	// Cancellation is destructive and cannot be undone by the guest.
	Array.prototype.forEach.call(root.querySelectorAll('[data-confirm]'), function (button) {
		var message = button.getAttribute('data-confirm');

		button.addEventListener('click', function (event) {
			if (!window.confirm(message)) {
				event.preventDefault();
			}
		});
	});

	// A form submitted with no slot (because the guest's party size emptied them
	// all) gets an explicit message instead of a silent browser bubble on a radio
	// they cannot see.
	form.addEventListener('submit', function (event) {
		var checked = form.querySelector('[data-cafecore-slot]:checked');

		if (!checked) {
			event.preventDefault();

			var error = root.querySelector('.cafecore-reservations__error');

			if (!error) {
				error = document.createElement('p');
				error.className = 'cafecore-reservations__error';
				error.setAttribute('role', 'alert');
				form.parentNode.insertBefore(error, form);
			}

			error.textContent = i18n.pickTime || 'Please choose a time.';

			if (typeof error.scrollIntoView === 'function') {
				error.scrollIntoView({ block: 'nearest' });
			}
		}
	});

	if (partySelect) {
		refresh();
	}
}());
