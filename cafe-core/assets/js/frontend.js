/**
 * CafePress – public behaviour.
 *
 * Phase 1 ships the shared utilities only (config, fetch helper, formatting).
 * Menu, cart and reservation controllers register themselves on
 * window.cafecore.apps and are added in their own phases, so this file stays
 * small on every page.
 */
(function () {
	'use strict';

	var config = window.cafecoreData || {};
	var i18n = config.i18n || {};

	/**
	 * Thin wrapper around fetch with the REST nonce and JSON handling.
	 *
	 * @param {string} path  Path relative to the REST namespace, e.g. 'menu'.
	 * @param {Object} [options] fetch options; body objects are JSON encoded.
	 * @return {Promise<*>}
	 */
	function api(path, options) {
		var opts = options || {};
		var headers = {
			'Content-Type': 'application/json',
			'X-WP-Nonce': config.nonce || ''
		};

		var body = opts.body;
		if (body && typeof body === 'object') {
			body = JSON.stringify(body);
		}

		return fetch((config.restUrl || '') + path.replace(/^\/+/, ''), {
			method: opts.method || (body ? 'POST' : 'GET'),
			credentials: 'same-origin',
			headers: headers,
			body: body
		}).then(function (response) {
			return response.json().catch(function () {
				return {};
			}).then(function (payload) {
				if (!response.ok) {
					var message = payload && payload.message ? payload.message : (i18n.error || 'Error');
					throw new Error(message);
				}
				return payload;
			});
		});
	}

	/**
	 * Escapes text for safe insertion into HTML built by JS.
	 *
	 * @param {string} value Raw value.
	 * @return {string}
	 */
	function escapeHtml(value) {
		return String(value === null || value === undefined ? '' : value)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#039;');
	}

	/**
	 * Client-side price formatting. The server remains authoritative; this is
	 * display only.
	 *
	 * @param {number} amount   Amount in the shop currency.
	 * @param {Object} [opts]   { decimals, persian }
	 * @return {string}
	 */
	function formatMoney(amount, opts) {
		var options = opts || {};
		var decimals = typeof options.decimals === 'number' ? options.decimals : 0;
		var value = Number(amount || 0).toFixed(decimals);

		var parts = value.split('.');
		parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, options.thousands || ',');

		var out = parts.join(options.decimal || '.');
		return options.persian ? out.replace(/[0-9]/g, function (d) {
			return '۰۱۲۳۴۵۶۷۸۹'[d];
		}) : out;
	}

	/**
	 * Debounce for search inputs.
	 *
	 * @param {Function} fn    Callback.
	 * @param {number}   delay Milliseconds.
	 * @return {Function}
	 */
	function debounce(fn, delay) {
		var timer = null;
		return function () {
			var args = arguments;
			var context = this;
			window.clearTimeout(timer);
			timer = window.setTimeout(function () {
				fn.apply(context, args);
			}, delay || 250);
		};
	}

	window.cafecore = window.cafecore || {};
	window.cafecore.api = api;
	window.cafecore.utils = {
		escapeHtml: escapeHtml,
		formatMoney: formatMoney,
		debounce: debounce
	};
	window.cafecore.i18n = i18n;
	window.cafecore.apps = window.cafecore.apps || {};
})();
