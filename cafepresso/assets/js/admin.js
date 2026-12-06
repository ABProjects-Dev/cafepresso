/**
 * CafePresso – admin behaviour.
 *
 * Vanilla JS, no build step. Everything degrades gracefully: without JS the
 * settings form still submits, the media fields simply keep their stored id.
 */
(function () {
	'use strict';

	var data = window.cafecoreAdmin || {};
	var i18n = data.i18n || {};

	/**
	 * Media picker fields (logo, favicon, category image…).
	 */
	function initMediaFields() {
		if (!window.wp || !window.wp.media) {
			return;
		}

		document.querySelectorAll('.cafecore-media').forEach(function (wrap) {
			var input = wrap.querySelector('input[type="hidden"]');
			var preview = wrap.querySelector('.cafecore-media__preview');
			var selectBtn = wrap.querySelector('.cafecore-media__select');
			var clearBtn = wrap.querySelector('.cafecore-media__clear');

			if (!input || !selectBtn) {
				return;
			}

			selectBtn.addEventListener('click', function (event) {
				event.preventDefault();

				var frame = window.wp.media({
					title: i18n.chooseImage || 'Choose image',
					button: { text: i18n.useImage || 'Use this image' },
					multiple: false,
					library: { type: 'image' }
				});

				frame.on('select', function () {
					var attachment = frame.state().get('selection').first().toJSON();
					input.value = attachment.id;

					if (preview) {
						var url = attachment.sizes && attachment.sizes.medium
							? attachment.sizes.medium.url
							: attachment.url;
						preview.innerHTML = '';
						var img = document.createElement('img');
						img.src = url;
						img.alt = '';
						preview.appendChild(img);
					}
				});

				frame.open();
			});

			if (clearBtn) {
				clearBtn.addEventListener('click', function (event) {
					event.preventDefault();
					input.value = '0';
					if (preview) {
						preview.innerHTML = '';
					}
				});
			}
		});
	}

	/**
	 * Gallery fields: add several images, remove one, keep the hidden input as a
	 * comma separated id list (the format ImageField::read_gallery() expects).
	 */
	function initGalleryFields() {
		if (!window.wp || !window.wp.media) {
			return;
		}

		document.querySelectorAll('.cafecore-gallery').forEach(function (wrap) {
			var input = wrap.querySelector('input[type="hidden"]');
			var list = wrap.querySelector('.cafecore-gallery__list');
			var selectBtn = wrap.querySelector('.cafecore-gallery__select');

			if (!input || !selectBtn || !list) {
				return;
			}

			var ids = function () {
				return (input.value || '')
					.split(',')
					.map(function (value) { return parseInt(value, 10); })
					.filter(function (value) { return !!value; });
			};

			var sync = function (next) {
				input.value = next.join(',');
			};

			var append = function (attachment) {
				if (ids().indexOf(parseInt(attachment.id, 10)) !== -1) {
					return;
				}

				var url = attachment.sizes && attachment.sizes.thumbnail
					? attachment.sizes.thumbnail.url
					: attachment.url;

				var item = document.createElement('li');
				item.setAttribute('data-id', String(attachment.id));

				var img = document.createElement('img');
				img.src = url;
				img.alt = '';
				item.appendChild(img);

				var remove = document.createElement('button');
				remove.type = 'button';
				remove.className = 'cafecore-gallery__remove';
				remove.setAttribute('aria-label', i18n.removeImage || 'Remove image');
				remove.innerHTML = '&times;';
				item.appendChild(remove);

				list.appendChild(item);
			};

			selectBtn.addEventListener('click', function (event) {
				event.preventDefault();

				var frame = window.wp.media({
					title: i18n.addImages || 'Add images',
					button: { text: i18n.useImages || 'Add to gallery' },
					multiple: 'add',
					library: { type: 'image' }
				});

				frame.on('select', function () {
					var selection = frame.state().get('selection');
					var next = ids();

					selection.each(function (model) {
						var attachment = model.toJSON();
						next.push(parseInt(attachment.id, 10));
						append(attachment);
					});

					sync(next);
				});

				frame.open();
			});

			list.addEventListener('click', function (event) {
				var button = event.target.closest('.cafecore-gallery__remove');
				if (!button) {
					return;
				}

				event.preventDefault();

				var item = button.closest('li');
				if (!item) {
					return;
				}

				var id = parseInt(item.getAttribute('data-id'), 10);

				sync(ids().filter(function (value) { return value !== id; }));
				item.remove();
			});
		});
	}

	/**
	 * "Reset to defaults" and any other destructive link asks once.
	 */
	function initConfirmations() {
		document.addEventListener('click', function (event) {
			var target = event.target.closest('[data-cafecore-confirm]');
			if (!target) {
				return;
			}

			var message = target.getAttribute('data-cafecore-confirm');
			if (message && !window.confirm(message)) {
				event.preventDefault();
			}
		});
	}

	/**
	 * Weekly hours: a closed day does not need times, so disable them for clarity
	 * (the server ignores them anyway when "closed" is checked).
	 */
	function initWeekToggles() {
		document.querySelectorAll('.cafecore-week tbody tr').forEach(function (row) {
			var toggle = row.querySelector('input[type="checkbox"]');
			if (!toggle) {
				return;
			}

			var times = row.querySelectorAll('input[type="time"]');

			var sync = function () {
				times.forEach(function (input) {
					input.disabled = toggle.checked;
					input.closest('td').style.opacity = toggle.checked ? '0.45' : '1';
				});
			};

			toggle.addEventListener('change', sync);
			sync();
		});
	}

	/**
	 * Small helper used by later phases: copy a value to the clipboard.
	 */
	function initCopyButtons() {
		document.addEventListener('click', function (event) {
			var button = event.target.closest('[data-cafecore-copy]');
			if (!button) {
				return;
			}

			event.preventDefault();
			var value = button.getAttribute('data-cafecore-copy');

			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(value).then(function () {
					var original = button.textContent;
					button.textContent = i18n.copied || 'Copied';
					window.setTimeout(function () {
						button.textContent = original;
					}, 1500);
				});
			}
		});
	}

	document.addEventListener('DOMContentLoaded', function () {
		initMediaFields();
		initGalleryFields();
		initConfirmations();
		initWeekToggles();
		initCopyButtons();
	});
})();
