/**
 * CafePresso – add-to-order controller.
 *
 * The form in the menu is a real form: it posts the product id, the chosen option
 * ids and the quantity to admin-post.php, and the server prices the line. With
 * JavaScript it is upgraded to a fetch() call so the guest stays on the menu and
 * gets an inline confirmation instead of a page reload.
 *
 * Nothing here computes a price. That is the whole point: the server is the only
 * authority, and this file only reports what it said.
 */
(function () {
	'use strict';

	var config = window.cafecoreData || {};
	var i18n = config.i18n || {};

	/**
	 * Reads the picked options out of a form.
	 *
	 * @param {HTMLFormElement} form Form.
	 * @return {string[]}
	 */
	function optionIds(form) {
		var selects = form.querySelectorAll('select[name="cafecore_options[]"]');
		var ids = [];

		Array.prototype.forEach.call(selects, function (select) {
			var value = (select.value || '').trim();
			if (value !== '') {
				ids.push(value);
			}
		});

		return ids;
	}

	/**
	 * Shows a short status line inside the item's action area.
	 *
	 * @param {HTMLFormElement} form    Form.
	 * @param {string}          message Message.
	 * @param {boolean}         isError Error styling.
	 * @return {void}
	 */
	function report(form, message, isError) {
		var node = form.querySelector('[data-order-status]');

		if (!node) {
			node = document.createElement('p');
			node.setAttribute('data-order-status', '');
			node.setAttribute('role', 'status');
			node.setAttribute('aria-live', 'polite');
			node.className = 'cafecore-menu__order-status';
			form.appendChild(node);
		}

		node.textContent = message;
		node.classList.toggle('is-error', !!isError);
	}

	/**
	 * Captures one add-to-order form.
	 *
	 * @param {HTMLFormElement} form Form.
	 * @return {void}
	 */
	function enhance(form) {
		var button = form.querySelector('[data-order-add]');
		var action = form.getAttribute('action') || '';

		if (!button || action === '' || typeof window.fetch !== 'function') {
			return;
		}

		form.addEventListener('submit', function (event) {
			event.preventDefault();

			var quantity = form.querySelector('input[name="cafecore_quantity"]');
			var body = new window.FormData();

			body.append('action', 'cafecore_add_to_order');
			body.append('cafecore_add_product', form.querySelector('input[name="cafecore_add_product"]').value);
			body.append('cafecore_quantity', quantity ? quantity.value : '1');

			optionIds(form).forEach(function (id) {
				body.append('cafecore_options[]', id);
			});

			var nonce = form.querySelector('input[name="_wpnonce"]');
			if (nonce) {
				body.append('_wpnonce', nonce.value);
			}

			button.disabled = true;
			report(form, i18n.adding || 'Adding…', false);

			// admin-post.php answers with a redirect; following it would leave the
			// menu, so the response is read for its status only.
			window.fetch(action, {
				method: 'POST',
				body: body,
				credentials: 'same-origin',
				redirect: 'follow'
			}).then(function (response) {
				button.disabled = false;

				if (!response.ok) {
					report(form, i18n.addFailed || 'Could not add.', true);
					return;
				}

				report(form, i18n.added || 'Added to the order', false);

				// The "Your order (n)" link is rendered hidden while the order is
				// empty. Count what the server just added — the quantity, not one
				// per click — and show the link.
				var cart = document.querySelector('[data-cafecore-cart-count]');
				if (cart) {
					var current = parseInt(cart.getAttribute('data-cafecore-cart-count'), 10);
					var next = (isNaN(current) ? 0 : current) + (parseInt(quantity ? quantity.value : '1', 10) || 1);

					cart.setAttribute('data-cafecore-cart-count', String(next));
					cart.hidden = false;

					var link = cart.querySelector('a');
					if (link) {
						link.textContent = link.textContent.replace(/\(\d+\)/, '(' + next + ')');
					}
				}
			}).catch(function () {
				button.disabled = false;
				report(form, i18n.addFailed || 'Could not add.', true);
			});
		});
	}

	/**
	 * Boot.
	 *
	 * @return {void}
	 */
	function boot() {
		Array.prototype.forEach.call(document.querySelectorAll('[data-order-form]'), enhance);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
