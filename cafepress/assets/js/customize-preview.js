/**
 * Customizer live preview.
 *
 * Writes the same CSS custom properties the server writes, so what the owner
 * drags is what the site does. No jQuery: the Customizer's own `wp.customize`
 * is the only dependency.
 */
(function () {
	'use strict';

	if (!window.wp || !window.wp.customize) {
		return;
	}

	var root = document.documentElement;

	var bind = function (settingId, property, format) {
		window.wp.customize(settingId, function (setting) {
			setting.bind(function (value) {
				if (!value) {
					return;
				}

				root.style.setProperty(property, format(value));
			});
		});
	};

	bind('cafepress_color_primary', '--cp-color-primary', String);
	bind('cafepress_color_accent', '--cp-color-accent', String);
	bind('cafepress_color_surface', '--cp-color-surface', String);
	bind('cafepress_color_ink', '--cp-color-ink', String);
	bind('cafepress_radius', '--cp-radius-card', function (value) {
		return Math.max(0, Math.min(48, parseInt(value, 10) || 0)) + 'px';
	});
	bind('cafepress_container', '--cp-container-width', function (value) {
		return Math.max(640, Math.min(1600, parseInt(value, 10) || 1180)) + 'px';
	});
})();
