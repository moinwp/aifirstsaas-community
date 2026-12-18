/**
 * AI First SaaS Community — Admin meta box JS.
 *
 * Manages repeatable community link rows: add, remove, validation.
 * Vanilla JS, no jQuery dependency.
 *
 * Data injected via wp_localize_script as window.aifirstCommunity:
 *   .platforms  — object of platform definitions
 *   .maxLinks   — max links per tool (10)
 *   .i18n       — translatable strings
 */
(function () {
	'use strict';

	var config    = window.aifirstCommunity || {};
	var platforms = config.platforms || {};
	var maxLinks  = config.maxLinks || 10;
	var i18n      = config.i18n || {};

	var container = document.getElementById('aifirst-community-links-container');
	var addBtn    = document.getElementById('aifirst-community-add-row');

	if (!container || !addBtn) {
		return;
	}

	function getRowCount() {
		return container.querySelectorAll('.aifirst-community-link-row').length;
	}

	function getNextIndex() {
		var rows = container.querySelectorAll('.aifirst-community-link-row');
		var max  = -1;

		rows.forEach(function (row) {
			var idx = parseInt(row.getAttribute('data-index'), 10);
			if (idx > max) {
				max = idx;
			}
		});

		return max + 1;
	}

	function updateAddButton() {
		addBtn.disabled = getRowCount() >= maxLinks;
	}

	function escapeAttr(str) {
		var el = document.createElement('span');
		el.textContent = str || '';
		return el.innerHTML.replace(/"/g, '&quot;');
	}

	function buildOptions(selected) {
		var html = '<option value="">' + escapeAttr(i18n.selectPlatform || 'Select platform') + '</option>';

		Object.keys(platforms).forEach(function (slug) {
			var p   = platforms[slug];
			var sel = selected === slug ? ' selected' : '';
			html += '<option value="' + escapeAttr(slug) + '"' + sel + '>'
				+ escapeAttr(p.display_name) + '</option>';
		});

		return html;
	}

	function createRow(index, data) {
		data = data || {};

		var div = document.createElement('div');
		div.className = 'aifirst-community-link-row';
		div.setAttribute('data-index', index);

		var prefix = 'aifirst_community[' + index + ']';

		div.innerHTML =
			'<select name="' + prefix + '[platform]" required>'
				+ buildOptions(data.platform || '')
			+ '</select>'
			+ '<input type="url" name="' + prefix + '[url]"'
				+ ' value="' + escapeAttr(data.url) + '"'
				+ ' placeholder="https://..." required maxlength="2048" />'
			+ '<input type="text" name="' + prefix + '[label]"'
				+ ' value="' + escapeAttr(data.label) + '"'
				+ ' placeholder="' + escapeAttr(i18n.labelPlaceholder || 'Label (optional)') + '"'
				+ ' maxlength="100" />'
			+ '<input type="text" name="' + prefix + '[description]"'
				+ ' value="' + escapeAttr(data.description) + '"'
				+ ' placeholder="' + escapeAttr(i18n.descPlaceholder || 'Description (optional)') + '"'
				+ ' maxlength="255" />'
			+ '<button type="button" class="button aifirst-community-remove-row">'
				+ escapeAttr(i18n.remove || 'Remove')
			+ '</button>';

		return div;
	}

	/* Add row */
	addBtn.addEventListener('click', function () {
		if (getRowCount() >= maxLinks) {
			return;
		}
		container.appendChild(createRow(getNextIndex()));
		updateAddButton();
	});

	/* Remove row (delegated) */
	container.addEventListener('click', function (e) {
		if (e.target.classList.contains('aifirst-community-remove-row')) {
			e.target.closest('.aifirst-community-link-row').remove();
			updateAddButton();
		}
	});

	/* URL validation on form submit */
	var form = container.closest('form');
	if (form) {
		form.addEventListener('submit', function (e) {
			var urls = container.querySelectorAll('input[type="url"]');
			for (var i = 0; i < urls.length; i++) {
				var val = urls[i].value.trim();
				if (val && !val.startsWith('https://')) {
					e.preventDefault();
					urls[i].focus();
					window.alert(i18n.httpsRequired || 'All community link URLs must use https://');
					return;
				}
			}

			if (getRowCount() > maxLinks) {
				e.preventDefault();
				window.alert(i18n.maxReached || 'Maximum 10 links per tool.');
			}
		});
	}

	updateAddButton();
})();
