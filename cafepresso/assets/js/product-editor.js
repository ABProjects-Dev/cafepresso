/**
 * CafePresso – product option group editor.
 *
 * Progressive enhancement: without JS the server-rendered groups are still
 * editable and saved correctly. This script only adds/removes rows, keeps the
 * template literals in sync with the PHP template, and fetches a preset copy from
 * the REST endpoint when the owner picks one.
 */
(function () {
	'use strict';

	var data = window.cafecoreAdmin || {};
	var i18n = data.i18n || {};

	var container = document.getElementById('cafecore-groups');
	if (!container) {
		return;
	}

	var template = document.getElementById('tmpl-cafecore-group');
	var nextIndex = parseInt(container.getAttribute('data-next-index') || '0', 10);

	/**
	 * Current number of groups; used to build unique ids for new rows.
	 *
	 * @return {number}
	 */
	function countGroups() {
		return container.querySelectorAll('.cafecore-group').length;
	}

	/**
	 * Resolves the group wrapper from any inner control.
	 *
	 * @param {Element} node Node.
	 * @return {Element|null}
	 */
	function groupOf(node) {
		return node ? node.closest('.cafecore-group') : null;
	}

	/**
	 * Re-numbers inputs after a removal, so the server receives a dense array and
	 * the default radio keeps matching its option ids.
	 *
	 * @param {Element} group Group element.
	 * @param {number}  index New index.
	 */
	function reindex(group, index) {
		group.setAttribute('data-group-index', String(index));
		group.querySelectorAll('[name]').forEach(function (input) {
			input.name = input.name.replace(/^cp_groups\[\d+\]/, 'cp_groups[' + index + ']');
		});
	}

	/**
	 * Adds a group from the PHP template.
	 *
	 * @return {Element|null} The new group element.
	 */
	function addEmptyGroup() {
		if (!template) {
			return null;
		}

		var index = nextIndex++;
		var html = template.innerHTML.replace(/cp_groups\[0\]/g, 'cp_groups[' + index + ']');

		var holder = document.createElement('div');
		holder.innerHTML = html.trim();

		var group = holder.firstElementChild;
		if (!group) {
			return null;
		}

		group.setAttribute('data-group-index', String(index));

		// Unique option ids inside the new group.
		group.querySelectorAll('input[name$="[id]"]').forEach(function (input, position) {
			if (input.name.indexOf('[options]') !== -1) {
				input.value = 'opt' + (position + 1) + '-' + index;
			} else if (input.name.indexOf('[id]') !== -1) {
				input.value = 'grp-new-' + index;
			}
		});

		container.appendChild(group);

		return group;
	}

	/**
	 * Adds an option row inside a group, cloning the last one as a template.
	 *
	 * @param {Element} group Group element.
	 */
	function addOption(group) {
		var body = group.querySelector('.cafecore-options-table tbody');
		if (!body) {
			return;
		}

		var rows = body.querySelectorAll('tr');
		var index = rows.length;
		var groupIndex = group.getAttribute('data-group-index');

		var proto = rows[rows.length - 1];
		var row = proto ? proto.cloneNode(true) : null;

		if (!row) {
			return;
		}

		row.querySelectorAll('[name]').forEach(function (input) {
			input.name = input.name.replace(/\[options\]\[\d+\]/, '[options][' + index + ']');

			if (input.name.indexOf('[options]') !== -1) {
				if (input.name.indexOf('[id]') !== -1) {
					input.value = 'opt' + (index + 1) + '-' + groupIndex;
				} else if (input.name.indexOf('[is_active]') !== -1) {
					input.checked = input.type === 'checkbox';
					input.value = input.type === 'checkbox' ? '1' : '0';
				} else if (input.name.indexOf('[label]') !== -1) {
					input.value = '';
				} else if (input.name.indexOf('[price_delta]') !== -1) {
					input.value = '0';
				}
			}

			if (input.type === 'radio') {
				input.name = 'cp_groups[' + groupIndex + '][default]';
				input.checked = false;
			}
		});

		body.appendChild(row);
	}

	/**
	 * Applies a preset returned by the REST endpoint into a new group block.
	 *
	 * @param {Object} preset Group data in the canonical shape.
	 */
	function applyPreset(preset) {
		var group = addEmptyGroup();
		if (!group || !preset) {
			return;
		}

		var index = group.getAttribute('data-group-index');
		var prefix = 'cp_groups[' + index + ']';

		group.querySelector('[name="' + prefix + '[title]"]').value = preset.title || '';
		group.querySelector('[name="' + prefix + '[description]"]').value = preset.description || '';
		group.querySelector('[name="' + prefix + '[selection]"]').value = preset.selection || 'single';
		group.querySelector('[name="' + prefix + '[required]"]').checked = !!preset.required;
		group.querySelector('[name="' + prefix + '[min_selected]"]').value = preset.min_selected || 0;
		group.querySelector('[name="' + prefix + '[max_selected]"]').value = preset.max_selected || 0;

		var idInput = group.querySelector('input[name="' + prefix + '[id]"]');
		if (idInput) {
			idInput.value = 'grp-' + (preset.preset_id || group.getAttribute('data-group-index'));
		}

		var presetInput = group.querySelector('input[name="' + prefix + '[preset_id]"]');
		if (presetInput) {
			presetInput.value = preset.preset_id || '';
		}

		var titleSpan = group.querySelector('.cafecore-group__title');
		if (titleSpan) {
			titleSpan.textContent = preset.title || '';
		}

		var body = group.querySelector('.cafecore-options-table tbody');
		var options = preset.options || [];

		if (!body) {
			return;
		}

		body.innerHTML = '';

		options.forEach(function (option, position) {
			var row = document.createElement('tr');
			var base = prefix + '[options][' + position + ']';
			var checkedDefault = option.is_default ? ' checked="checked"' : '';
			var checkedActive = option.is_active ? ' checked="checked"' : '';
			var escaped = function (value) {
				return String(value == null ? '' : value)
					.replace(/&/g, '&amp;')
					.replace(/</g, '&lt;')
					.replace(/"/g, '&quot;');
			};

			row.innerHTML =
				'<td>' +
					'<input type="hidden" name="' + base + '[id]" value="' + escaped(option.id) + '" />' +
					'<input type="text" name="' + base + '[label]" value="' + escaped(option.label) + '" />' +
				'</td>' +
				'<td><input type="number" step="0.01" class="small-text" name="' + base + '[price_delta]" value="' + escaped(option.price_delta) + '" /></td>' +
				'<td class="cafecore-center"><input type="radio" name="' + prefix + '[default]" value="' + escaped(option.id) + '"' + checkedDefault + ' /></td>' +
				'<td class="cafecore-center">' +
					'<input type="hidden" name="' + base + '[is_active]" value="0" />' +
					'<input type="checkbox" name="' + base + '[is_active]" value="1"' + checkedActive + ' />' +
				'</td>' +
				'<td class="cafecore-center"><button type="button" class="button-link cafecore-option__remove" aria-label="' + (i18n.remove || 'Remove') + '">&times;</button></td>';

			body.appendChild(row);
		});
	}

	/**
	 * Fetches a preset through the REST endpoint (capability-checked server side).
	 *
	 * @param {number} presetId Preset id.
	 */
	function loadPreset(presetId) {
		if (!data.ajaxUrl) {
			return;
		}

		var body = new URLSearchParams();
		body.append('action', 'cafecore_get_preset');
		body.append('nonce', data.nonce || '');
		body.append('preset_id', String(presetId));

		fetch(data.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body.toString()
		})
			.then(function (response) { return response.json(); })
			.then(function (payload) {
				if (!payload || !payload.success || !payload.data) {
					window.alert(i18n.error || 'Error');
					return;
				}
				applyPreset(payload.data);
			})
			.catch(function () {
				window.alert(i18n.error || 'Error');
			});
	}

	/* ---------- Event wiring ---------- */

	var addGroupBtn = document.getElementById('cafecore-add-group');
	if (addGroupBtn) {
		addGroupBtn.addEventListener('click', function () {
			var group = addEmptyGroup();
			if (group) {
				var title = group.querySelector('input[name$="[title]"]');
				if (title) {
					title.focus();
				}
			}
		});
	}

	var addPresetBtn = document.getElementById('cafecore-add-preset');
	var presetSelect = document.getElementById('cafecore-preset-select');
	if (addPresetBtn && presetSelect) {
		addPresetBtn.addEventListener('click', function () {
			var value = parseInt(presetSelect.value || '0', 10);
			if (!value) {
				return;
			}
			if (countGroups() >= 12) {
				window.alert(i18n.tooManyGroups || 'Too many groups');
				return;
			}
			loadPreset(value);
			presetSelect.value = '';
		});
	}

	container.addEventListener('click', function (event) {
		var removeGroup = event.target.closest('.cafecore-group__remove');
		if (removeGroup) {
			var group = groupOf(removeGroup);
			if (group) {
				group.remove();
				container.querySelectorAll('.cafecore-group').forEach(reindex);
			}
			return;
		}

		var addOptionBtn = event.target.closest('.cafecore-option__add');
		if (addOptionBtn) {
			addOption(groupOf(addOptionBtn));
			return;
		}

		var removeOption = event.target.closest('.cafecore-option__remove');
		if (removeOption) {
			var row = removeOption.closest('tr');
			var groupOfRow = groupOf(removeOption);
			if (row && groupOfRow) {
				var body = row.parentNode;
				row.remove();

				if (!body.querySelector('tr')) {
					addOption(groupOfRow);
				}
			}
		}
	});
})();
