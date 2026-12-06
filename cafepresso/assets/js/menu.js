/**
 * CafePresso – public menu controller.
 *
 * The HTML is already complete when this file runs (see Frontend\Menu). Nothing
 * here fetches data, so:
 *   - no JavaScript  → the whole menu is there, every <details> opens;
 *   - JavaScript     → category tabs, live search, sort, pagination and the
 *                      product dialog work without a reload.
 *
 * Registered as window.cafecore.apps.menu and booted on DOMContentLoaded, so the
 * shared helpers in frontend.js never depend on a menu being on the page.
 */
(function () {
	'use strict';

	var utils = (window.cafecore && window.cafecore.utils) || {};
	var i18n = (window.cafecore && window.cafecore.i18n) || {};

	/**
	 * Reads a numeric data attribute with a fallback.
	 *
	 * @param {HTMLElement} node Element.
	 * @param {string}      name Attribute name (without "data-").
	 * @param {number}      fallback Value when absent or not numeric.
	 * @return {number}
	 */
	function numberAttr(node, name, fallback) {
		var value = parseInt(node.getAttribute('data-' + name), 10);
		return isNaN(value) || value < 1 ? fallback : value;
	}

	/**
	 * Controller for one [data-cafecore-menu] root.
	 *
	 * @param {HTMLElement} root Menu root.
	 */
	function Menu(root) {
		this.root = root;
		this.items = Array.prototype.slice.call(root.querySelectorAll('[data-menu-item]'));
		this.search = root.querySelector('[data-menu-search]');
		this.sort = root.querySelector('[data-menu-sort]');
		this.status = root.querySelector('[data-menu-status]');
		this.empty = root.querySelector('[data-menu-no-results]');
		this.pagination = root.querySelector('[data-menu-pagination]');
		this.categoryLinks = Array.prototype.slice.call(root.querySelectorAll('[data-category-filter]'));
		this.perPage = numberAttr(root, 'per-page', 24);
		this.category = root.getAttribute('data-category') || '';
		this.sortKey = root.getAttribute('data-sort') || 'menu_order';
		this.page = 1;
		this.query = '';
	}

	/**
	 * Items that pass the current filters, in the current sort order.
	 *
	 * Sorting is applied to DOM nodes (appending them in order), never to the
	 * data attributes, so the markup stays the server's single source of truth.
	 *
	 * @return {HTMLElement[]}
	 */
	Menu.prototype.visibleItems = function () {
		var query = this.query;
		var category = this.category;

		return this.items.filter(function (node) {
			var matchesCategory = !category || (' ' + node.getAttribute('data-categories') + ' ').indexOf(' ' + category + ' ') !== -1;

			if (!matchesCategory) {
				return false;
			}

			return !query || (node.getAttribute('data-search') || '').indexOf(query) !== -1;
		});
	};

	/**
	 * @param {HTMLElement[]} items Filtered items.
	 * @return {HTMLElement[]}
	 */
	Menu.prototype.sortedItems = function (items) {
		var key = this.sortKey;

		if (key === 'menu_order') {
			return items;
		}

		return items.slice().sort(function (a, b) {
			var aPrice = parseFloat(a.getAttribute('data-price')) || 0;
			var bPrice = parseFloat(b.getAttribute('data-price')) || 0;
			var aIndex = numberAttr(a, 'index', 0);
			var bIndex = numberAttr(b, 'index', 0);

			if (key === 'price_asc') {
				return aPrice - bPrice;
			}

			if (key === 'price_desc') {
				return bPrice - aPrice;
			}

			if (key === 'newest') {
				// The server renders "newest first" already, so the DOM order is it.
				return aIndex - bIndex;
			}

			return aIndex - bIndex;
		});
	};

	/**
	 * Applies filters, sort and pagination to the DOM.
	 *
	 * @return {void}
	 */
	Menu.prototype.render = function () {
		var filtered = this.sortedItems(this.visibleItems());
		var pages = Math.max(1, Math.ceil(filtered.length / this.perPage));
		var page = Math.min(this.page, pages);
		var start = (page - 1) * this.perPage;
		var list = this.root.querySelector('[data-menu-items]');
		var self = this;

		if (list) {
			filtered.forEach(function (node) {
				list.appendChild(node);
			});
		}

		this.items.forEach(function (node) {
			var position = filtered.indexOf(node);
			node.hidden = position === -1 || position < start || position >= start + self.perPage;
		});

		this.page = page;

		if (this.empty) {
			this.empty.hidden = filtered.length !== 0;
		}

		if (this.status) {
			this.status.textContent = filtered.length === 0
				? (i18n.noResults || '')
				: filtered.length + ' ' + (i18n.items || 'items');
		}

		this.renderPagination(pages, page);
	};

	/**
	 * Builds numbered page buttons (a `<nav>` of buttons: no reload, no URLs that
	 * a crawler would index as separate pages).
	 *
	 * @param {number} pages Total pages.
	 * @param {number} page  Current page.
	 * @return {void}
	 */
	Menu.prototype.renderPagination = function (pages, page) {
		if (!this.pagination) {
			return;
		}

		var self = this;

		this.pagination.textContent = '';
		this.pagination.hidden = pages < 2;

		if (pages < 2) {
			return;
		}

		var addButton = function (label, target, options) {
			var opts = options || {};
			var button = document.createElement('button');

			button.type = 'button';
			button.className = 'cafecore-button cafecore-button--ghost cafecore-menu__page';
			button.textContent = label;
			button.setAttribute('data-page', String(target));
			button.setAttribute('aria-label', opts.ariaLabel || label);

			if (opts.current) {
				button.classList.add('is-current');
				button.setAttribute('aria-current', 'page');
			}

			if (opts.disabled) {
				button.disabled = true;
			} else {
				button.addEventListener('click', function () {
					self.page = target;
					self.render();
					self.root.scrollIntoView({ behavior: 'smooth', block: 'start' });
				});
			}

			self.pagination.appendChild(button);
		};

		addButton(i18n.previous || '‹', page - 1, { disabled: page <= 1, ariaLabel: i18n.previous || 'Previous page' });

		for (var i = 1; i <= pages; i++) {
			addButton(String(i), i, { current: i === page });
		}

		addButton(i18n.next || '›', page + 1, { disabled: page >= pages, ariaLabel: i18n.next || 'Next page' });
	};

	/**
	 * Category tabs.
	 *
	 * @return {void}
	 */
	Menu.prototype.bindCategories = function () {
		var self = this;

		this.categoryLinks.forEach(function (link) {
			link.addEventListener('click', function (event) {
				// Without JS these are real links that reload the filtered page.
				event.preventDefault();

				self.category = link.getAttribute('data-category-filter') || '';
				self.page = 1;

				self.categoryLinks.forEach(function (other) {
					other.classList.toggle('is-active', other === link);

					if (other === link) {
						other.setAttribute('aria-current', 'page');
					} else {
						other.removeAttribute('aria-current');
					}
				});

				self.render();
			});
		});
	};

	/**
	 * Search box, debounced by the shared helper.
	 *
	 * @return {void}
	 */
	Menu.prototype.bindSearch = function () {
		if (!this.search) {
			return;
		}

		var self = this;
		var update = function () {
			// The same folding the server applied to `data-search`; without it a
			// Persian word typed with the other keyboard's letters found nothing.
			self.query = utils.searchKey
				? utils.searchKey(self.search.value || '')
				: (self.search.value || '').trim().toLowerCase();
			self.page = 1;
			self.render();
		};

		this.search.addEventListener('input', utils.debounce ? utils.debounce(update, 200) : update);
	};

	/**
	 * Sort select.
	 *
	 * @return {void}
	 */
	Menu.prototype.bindSort = function () {
		if (!this.sort) {
			return;
		}

		var self = this;

		this.sort.addEventListener('change', function () {
			self.sortKey = self.sort.value;
			self.page = 1;
			self.render();
		});
	};

	/**
	 * Product dialog. Uses <dialog> when present, falls back to an inline panel
	 * that simply reveals the card (the details element already has the content).
	 *
	 * @return {void}
	 */
	Menu.prototype.bindDialog = function () {
		var root = this.root;
		var self = this;

		root.addEventListener('click', function (event) {
			var trigger = event.target.closest ? event.target.closest('[data-menu-details]') : null;

			if (!trigger) {
				return;
			}

			var id = trigger.getAttribute('data-menu-details') || '';
			// The id comes from the page, so it is escaped before it becomes part
			// of a selector: an id with a quote or a bracket would otherwise throw
			// and take the whole click handler down with it.
			var escape = (utils && typeof utils.cssEscape === 'function') ? utils.cssEscape : function (value) {
				return String(value).replace(/["\\\]\[]/g, '\\$&');
			};
			var template = root.querySelector('[data-menu-template="' + escape(id) + '"]');

			if (!template) {
				return;
			}

			self.openDialog(template, trigger);
		});
	};

	/**
	 * Opens the modal with the content of the item template.
	 *
	 * @param {HTMLTemplateElement} template Item template.
	 * @param {HTMLElement}         trigger  The button that opened it.
	 * @return {void}
	 */
	/**
	 * Closes the product dialog and puts focus back where it came from.
	 *
	 * The native dialog closes itself on Escape, but the fallback path (an element
	 * with the `open` attribute, used where `showModal` does not exist) does not,
	 * so both paths go through here. Losing focus to `<body>` on close is the
	 * classic way a modal makes a keyboard user start over from the top.
	 *
	 * @param {HTMLElement} dialog  The open dialog.
	 * @param {HTMLElement} trigger The control that opened it.
	 * @return {void}
	 */
	function closeDialog(dialog, trigger) {
		if (!dialog) {
			return;
		}

		if (typeof dialog.close === 'function' && dialog.hasAttribute('open')) {
			dialog.close();
		}

		dialog.removeAttribute('open');
		dialog.setAttribute('aria-hidden', 'true');

		if (trigger && typeof trigger.focus === 'function') {
			trigger.focus();
		}
	}

	/**
	 * Opens the modal with the content of the item template.
	 *
	 * @param {HTMLTemplateElement} template Item template.
	 * @param {HTMLElement}         trigger  The button that opened it.
	 * @return {void}
	 */
	Menu.prototype.openDialog = function (template, trigger) {
		var dialog = this.root.querySelector('[data-menu-dialog]');

		if (!dialog) {
			dialog = document.createElement('dialog');
			dialog.className = 'cafecore-dialog cafecore-menu__dialog';
			dialog.setAttribute('data-menu-dialog', '');
			// A dialog is only a dialog to a screen reader when it says so, and it
			// needs a name: the close button alone reads as "Close, dialog".
			dialog.setAttribute('role', 'dialog');
			dialog.setAttribute('aria-modal', 'true');
			dialog.setAttribute('aria-label', i18n.details || 'Product details');

			var close = document.createElement('button');
			close.type = 'button';
			close.className = 'cafecore-button cafecore-button--ghost cafecore-dialog__close';
			close.setAttribute('data-menu-close', '');
			close.textContent = i18n.close || 'Close';

			var body = document.createElement('div');
			body.className = 'cafecore-dialog__body';

			dialog.appendChild(close);
			dialog.appendChild(body);
			this.root.appendChild(dialog);

			dialog.addEventListener('keydown', function (event) {
				if (event.key === 'Escape' || event.key === 'Esc') {
					event.preventDefault();
					closeDialog(dialog, dialog.cafecoreTrigger);
				}
			});

			close.addEventListener('click', function () {
				closeDialog(dialog, dialog.cafecoreTrigger);
			});

			dialog.addEventListener('click', function (event) {
				if (event.target === dialog) {
					closeDialog(dialog, dialog.cafecoreTrigger);
				}
			});
		}

		dialog.cafecoreTrigger = trigger;

		var body = dialog.querySelector('.cafecore-dialog__body');
		body.textContent = '';

		if (template.content && template.content.cloneNode) {
			body.appendChild(template.content.cloneNode(true));
		}

		dialog.removeAttribute('aria-hidden');

		if (typeof dialog.showModal === 'function') {
			dialog.showModal();
		} else {
			dialog.setAttribute('open', 'open');
		}

		var closeButton = dialog.querySelector('[data-menu-close]');

		if (closeButton && typeof closeButton.focus === 'function') {
			closeButton.focus();
		}
	};

	/**
	 * Boot.
	 *
	 * @return {void}
	 */
	Menu.prototype.start = function () {
		this.bindCategories();
		this.bindSearch();
		this.bindSort();
		this.bindDialog();
		this.render();
	};

	/**
	 * Initialises every menu on the page.
	 *
	 * @return {void}
	 */
	function boot() {
		Array.prototype.forEach.call(document.querySelectorAll('[data-cafecore-menu]'), function (node) {
			node.classList.add('is-enhanced');
			new Menu(node).start();
		});
	}

	window.cafecore = window.cafecore || {};
	window.cafecore.apps = window.cafecore.apps || {};
	window.cafecore.apps.menu = Menu;

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
