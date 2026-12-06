/**
 * CafePresso – Elementor widget behaviour.
 *
 * Two small enhancements, each of which the markup already works without:
 *
 *  - gallery lightbox: without this script every image is a plain link to the
 *    full-size file;
 *  - dismissible notice: without this script the close button is not rendered at
 *    all, so a guest never sees a control that does nothing.
 *
 * No build step, no framework, no globals beyond one namespaced object.
 */
(function () {
	'use strict';

	var doc = document;

	/* ------------------------------------------------------------------ *
	 * Gallery lightbox
	 * ------------------------------------------------------------------ */

	var FOCUSABLE = 'a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"])';

	function lightboxStrings() {
		var config = window.cafecoreData && window.cafecoreData.i18n ? window.cafecoreData.i18n : {};

		return {
			close: config.close || 'Close',
			previous: config.previous || 'Previous page',
			next: config.next || 'Next page'
		};
	}

	/**
	 * Builds the dialog once, lazily, on the first click.
	 *
	 * @param {Element[]} items Gallery links, in visual order.
	 * @return {{root: Element, image: Element, open: Function}}
	 */
	function createLightbox(items) {
		var strings = lightboxStrings();
		var root = doc.createElement('div');
		var image = doc.createElement('img');
		var close = doc.createElement('button');
		var prev = doc.createElement('button');
		var next = doc.createElement('button');
		var index = 0;
		var opener = null;

		root.className = 'cafecore-lightbox';
		root.setAttribute('role', 'dialog');
		root.setAttribute('aria-modal', 'true');
		root.hidden = true;

		image.className = 'cafecore-lightbox__image';
		image.alt = '';

		close.type = 'button';
		close.className = 'cafecore-lightbox__close';
		close.setAttribute('aria-label', strings.close);
		close.innerHTML = '&times;';

		prev.type = 'button';
		prev.className = 'cafecore-lightbox__nav cafecore-lightbox__nav--prev';
		prev.setAttribute('aria-label', strings.previous);
		prev.innerHTML = '&#8249;';

		next.type = 'button';
		next.className = 'cafecore-lightbox__nav cafecore-lightbox__nav--next';
		next.setAttribute('aria-label', strings.next);
		next.innerHTML = '&#8250;';

		root.appendChild(prev);
		root.appendChild(image);
		root.appendChild(next);
		root.appendChild(close);
		doc.body.appendChild(root);

		function single() {
			return items.length < 2;
		}

		function show(position) {
			index = (position + items.length) % items.length;

			var link = items[index];
			var thumb = link.querySelector('img');

			image.src = link.getAttribute('href');
			image.alt = thumb ? thumb.getAttribute('alt') || '' : '';

			prev.hidden = single();
			next.hidden = single();
		}

		function closeBox() {
			root.hidden = true;
			doc.documentElement.classList.remove('cafecore-lightbox-open');

			if (opener && typeof opener.focus === 'function') {
				opener.focus();
			}
		}

		close.addEventListener('click', closeBox);
		prev.addEventListener('click', function () {
			show(index - 1);
		});
		next.addEventListener('click', function () {
			show(index + 1);
		});

		root.addEventListener('click', function (event) {
			// A click on the backdrop closes; a click on the image does not.
			if (event.target === root) {
				closeBox();
			}
		});

		doc.addEventListener('keydown', function (event) {
			if (root.hidden) {
				return;
			}

			if ('Escape' === event.key) {
				event.preventDefault();
				closeBox();
				return;
			}

			if ('ArrowLeft' === event.key) {
				event.preventDefault();
				show(index - 1);
				return;
			}

			if ('ArrowRight' === event.key) {
				event.preventDefault();
				show(index + 1);
				return;
			}

			if ('Tab' !== event.key) {
				return;
			}

			// Keep focus inside the dialog: it is modal.
			var focusable = root.querySelectorAll(FOCUSABLE);
			if (!focusable.length) {
				return;
			}

			var first = focusable[0];
			var last = focusable[focusable.length - 1];

			if (event.shiftKey && doc.activeElement === first) {
				event.preventDefault();
				last.focus();
			} else if (!event.shiftKey && doc.activeElement === last) {
				event.preventDefault();
				first.focus();
			}
		});

		return {
			open: function (position, trigger) {
				opener = trigger || null;
				show(position);
				root.hidden = false;
				doc.documentElement.classList.add('cafecore-lightbox-open');
				close.focus();
			}
		};
	}

	function initGallery(gallery) {
		var links = Array.prototype.slice.call(gallery.querySelectorAll('[data-cafecore-lightbox-item]'));

		if (!links.length) {
			return;
		}

		var box = null;

		links.forEach(function (link, position) {
			link.addEventListener('click', function (event) {
				// Leave modified clicks alone: ctrl/cmd-click should still open a
				// full-size image in a new tab, and the href is a real URL.
				if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || 0 !== event.button) {
					return;
				}

				if (!box) {
					box = createLightbox(links);
				}

				event.preventDefault();
				box.open(position, link);
			});
		});
	}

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

		Array.prototype.forEach.call(scope.querySelectorAll('[data-cafecore-lightbox]'), initGallery);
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
