/**
 * CafePresso – public behaviour.
 *
 * Shared utilities only: config, escaping and formatting. Menu, cart and
 * reservation controllers register themselves on window.cafecore.apps and are
 * loaded as separate deferred files, so every page does not carry every
 * controller. There is no fetch helper here on purpose — nothing on the public
 * site talks to a REST namespace that does not exist (Phase 9 removed the
 * advertised-but-empty `cafecore.api`; all writes are real form posts to
 * admin-post.php).
 */
(function () {
	'use strict';

	var config = window.cafecoreData || {};
	var i18n = config.i18n || {};

	/**
	 * Escapes a value for safe interpolation into a selector.
	 *
	 * `CSS.escape` where it exists, and a manual fallback where it does not, so a
	 * "jump to element with this id" call can never be steered by a data attribute
	 * that arrived from the page.
	 *
	 * @param {string} value Raw value.
	 * @return {string}
	 */
	function cssEscape(value) {
		if (window.CSS && typeof window.CSS.escape === 'function') {
			return window.CSS.escape(String(value));
		}

		return String(value).replace(/["\\\]\[#.:>+~*^$|=()\s]/g, '\\$&');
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
	window.cafecore.utils = {
		escapeHtml: escapeHtml,
		formatMoney: formatMoney,
		debounce: debounce,
		cssEscape: cssEscape
	};
	window.cafecore.i18n = i18n;
	window.cafecore.apps = window.cafecore.apps || {};
})();
