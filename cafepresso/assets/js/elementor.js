/**
 * CafePresso – Elementor widget behaviour.
 *
 * One small enhancement, which the markup already works without:
 *
 *  - dismissible notice: without this script the close button is not rendered at
 *    all, so a guest never sees a control that does nothing.
 *
 * No build step, no framework, no globals beyond one namespaced object.
 */
(function () {
	'use strict';

	var doc = document;

	/* ------------------------------------------------------------------ *
	 * Dismissible notices
	 * ------------------------------------------------------------------ */

	function noticeKey(notice) {
		var identifier = notice.getAttribute('data-cafecore-notice-id');

		if (!identifier) {
			var text = notice.textContent || '';
			identifier = '';

			for (var i = 0; i < text.length; i += 1) {
				identifier += text.charCodeAt(i).toString(36);
			}
		}

		return 'cafecore-notice:' + identifier;
	}

	function initNotice(notice) {
		var button = notice.querySelector('[data-cafecore-dismiss]');

		if (!button) {
			return;
		}

		var key = noticeKey(notice);

		try {
			if ('hidden' === window.sessionStorage.getItem(key)) {
				notice.hidden = true;
				return;
			}
		} catch (error) {
			// Storage disabled (private mode, blocked cookies): the notice simply
			// cannot be remembered, which is better than throwing.
		}

		button.addEventListener('click', function () {
			notice.hidden = true;

			try {
				window.sessionStorage.setItem(key, 'hidden');
			} catch (error) {
				// Nothing to do: the notice is already hidden for this page.
			}
		});
	}

	/* ------------------------------------------------------------------ *
	 * Boot
	 * ------------------------------------------------------------------ */

	function init(root) {
		var scope = root || doc;

		Array.prototype.forEach.call(scope.querySelectorAll('.cafecore-notice-widget'), initNotice);
	}

	if ('loading' === doc.readyState) {
		doc.addEventListener('DOMContentLoaded', function () {
			init(doc);
		});
	} else {
		init(doc);
	}

	// Elementor re-renders widgets in the editor without a page reload.
	if (window.jQuery) {
		window.jQuery(window).on('elementor/frontend/init', function () {
			if (!window.elementorFrontend || !window.elementorFrontend.hooks) {
				return;
			}

			window.elementorFrontend.hooks.addAction(
				'frontend/element_ready/global',
				function ($scope) {
					init($scope && $scope[0] ? $scope[0] : doc);
				}
			);
		});
	}
}());
