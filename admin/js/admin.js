/*
 * CartWin: admin screens. Plain JavaScript, no dependencies.
 * Everything in here is optional help: the screens also work without it.
 */
(function () {
	'use strict';

	var cfg = window.cartwinAdmin || {};

	function byId(id) {
		return document.getElementById(id);
	}

	function all(selector, root) {
		return Array.prototype.slice.call((root || document).querySelectorAll(selector));
	}

	function closest(element, selector) {
		return element && element.closest ? element.closest(selector) : null;
	}

	function hasClass(element, name) {
		return !!element && !!element.classList && element.classList.contains(name);
	}

	/* ------------------------------------------------------------------ *
	 * Confirmations
	 * ------------------------------------------------------------------ */

	document.addEventListener(
		'click',
		function (event) {
			var link = closest(event.target, 'a.cartwin-confirm');
			if (link && !window.confirm(cfg.confirm || 'Are you sure?')) {
				event.preventDefault();
			}
		},
		true
	);

	/* ------------------------------------------------------------------ *
	 * The bar of tabs: "Reports" leads to the Message Log; its small menu opens on hover
	 * and with the keyboard. On a screen without hover (a phone) the first tap opens the
	 * menu, and a second tap follows the link.
	 * ------------------------------------------------------------------ */

	var opensOnHover = !window.matchMedia || window.matchMedia('(hover: hover)').matches;

	document.addEventListener(
		'click',
		function (event) {
			var trigger = closest(event.target, '.cartwin-menu > .cartwin-tab');
			var inside = closest(event.target, '.cartwin-menu');

			// A click elsewhere closes the menu.
			all('.cartwin-menu.is-open').forEach(function (menu) {
				if (menu !== inside) {
					menu.classList.remove('is-open');
				}
			});

			if (!trigger) {
				return;
			}
			var menu = closest(trigger, '.cartwin-menu');
			if (!opensOnHover && !hasClass(menu, 'is-open')) {
				event.preventDefault();
				menu.classList.add('is-open');
			}
		},
		false
	);

	document.addEventListener(
		'keydown',
		function (event) {
			if (event.key === 'Escape') {
				all('.cartwin-menu.is-open').forEach(function (menu) {
					menu.classList.remove('is-open');
				});
			}
		},
		false
	);

	/* ------------------------------------------------------------------ *
	 * A new template: the channel chosen opens the editor of that channel
	 * ------------------------------------------------------------------ */

	var channel = byId('cartwin_template_channel');
	if (channel) {
		channel.addEventListener(
			'change',
			function () {
				window.location.href = (cfg.newTemplate || '') + '&channel=' + encodeURIComponent(channel.value);
			},
			false
		);
	}

	/* ------------------------------------------------------------------ *
	 * Period selector: the date boxes only matter for a custom range
	 * ------------------------------------------------------------------ */

	document.addEventListener(
		'change',
		function (event) {
			if (!hasClass(event.target, 'cartwin-period') || !event.target.parentNode) {
				return;
			}
			var range = event.target.parentNode.querySelector('.cartwin-custom-range');
			if (range) {
				range.classList.toggle('hidden', event.target.value !== 'custom');
			}
		},
		true
	);

	/* ------------------------------------------------------------------ *
	 * Copy a link
	 * ------------------------------------------------------------------ */

	document.addEventListener(
		'click',
		function (event) {
			var button = closest(event.target, '.cartwin-copy');
			var field = button ? byId(button.getAttribute('data-copy')) : null;
			var copied = false;

			if (!field) {
				return;
			}
			event.preventDefault();
			field.select();
			try {
				copied = document.execCommand('copy');
			} catch (error) {
				copied = false;
			}
			button.textContent = copied ? (cfg.copied || 'Copied') : 'Ctrl+C';
		},
		true
	);

	/* ------------------------------------------------------------------ *
	 * Template editor
	 * ------------------------------------------------------------------ */

	// The field the store owner last typed in, where a clicked merge tag goes.
	var lastField = null;

	document.addEventListener('focusin', function (event) {
		var element = event.target;
		if (element && (element.tagName === 'TEXTAREA' || (element.tagName === 'INPUT' && element.type === 'text'))) {
			lastField = element;
		}
	});

	function insertTag(tag) {
		var editor = window.tinymce ? window.tinymce.get('cartwin_body') : null;

		// The visual editor only takes the tag while it is the active tab; on the text tab the
		// textarea does. (isHidden is a method of the editor: it has to be called.)
		if (editor && !editor.isHidden()) {
			editor.execCommand('mceInsertContent', false, tag);
			editor.focus();
			return;
		}

		var field = lastField && document.body.contains(lastField) ? lastField : (byId('cartwin_body') || document.querySelector('textarea.cartwin-tag-target'));
		if (!field) {
			return;
		}

		var start = field.selectionStart || 0;
		var end = field.selectionEnd || 0;
		field.value = field.value.slice(0, start) + tag + field.value.slice(end);
		field.selectionStart = field.selectionEnd = start + tag.length;
		field.focus();
	}

	document.addEventListener(
		'click',
		function (event) {
			var link = closest(event.target, 'a.cartwin-tag');
			if (link) {
				event.preventDefault();
				insertTag(link.getAttribute('data-tag') || '');
			}
		},
		true
	);

	// WhatsApp template mode hides the fields that only apply to approved templates.
	var waMode = byId('cartwin_wa_mode');
	if (waMode) {
		var syncWaMode = function () {
			var template = waMode.value === 'template';
			all('.cartwin-wa-template-only').forEach(function (row) {
				row.style.display = template ? '' : 'none';
			});
			all('.cartwin-wa-template-note').forEach(function (note) {
				note.style.display = template ? '' : 'none';
			});
		};
		waMode.addEventListener('change', syncWaMode);
		syncWaMode();
	}

	// Email preview of the saved template, shown in a modal.
	var previewButton = byId('cartwin-preview-button');
	if (previewButton && window.fetch) {
		var previewModal = byId('cartwin-preview-modal');
		var previewFrame = byId('cartwin-preview-frame');
		var closePreview = function () {
			if (previewModal) {
				previewModal.hidden = true;
			}
			previewFrame.srcdoc = '';
		};
		if (previewModal) {
			var closers = previewModal.querySelectorAll('[data-cartwin-modal-close]');
			for (var c = 0; c < closers.length; c++) {
				closers[c].addEventListener('click', closePreview);
			}
			document.addEventListener('keydown', function (e) {
				if (27 === e.keyCode && previewModal && !previewModal.hidden) {
					closePreview();
				}
			});
		}

		previewButton.addEventListener('click', function () {
			previewButton.disabled = true;

			window
				.fetch(cfg.ajaxUrl + '?action=cartwin_preview', {
					method: 'POST',
					credentials: 'same-origin',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
					body: 'nonce=' + encodeURIComponent(previewButton.getAttribute('data-nonce') || '') + '&id=' + encodeURIComponent(previewButton.getAttribute('data-id') || '')
				})
				.then(function (response) {
					return response.json();
				})
				.then(
					function (json) {
						var data = (json && json.data) || {};
						previewButton.disabled = false;
						previewFrame.srcdoc = data.html || '<p>' + (data.message || 'The preview is not available.') + '</p>';
						if (previewModal) {
							previewModal.hidden = false;
						}
					},
					function () {
						previewButton.disabled = false;
					}
				);
		});
	}

	/* ------------------------------------------------------------------ *
	 * Rule editor
	 * ------------------------------------------------------------------ */

	var conditions = byId('cartwin-conditions');
	var rowTemplate = byId('cartwin-condition-template');

	if (conditions && rowTemplate) {
		var rowIndex = 1000;
		var searchTimer = null;
		var searchId = 0;

		// Only the operator and value controls that fit the chosen condition type are visible.
		var syncRow = function (row) {
			var type = row.querySelector('.cartwin-cond-type').value;
			all('.cartwin-cond-op, .cartwin-cond-input', row).forEach(function (element) {
				var types = (element.getAttribute('data-for') || '').split(/\s+/);
				element.classList.toggle('cartwin-show', types.indexOf(type) !== -1);
			});
		};

		all('.cartwin-condition').forEach(syncRow);

		conditions.addEventListener('change', function (event) {
			if (hasClass(event.target, 'cartwin-cond-type')) {
				syncRow(closest(event.target, '.cartwin-condition'));
			}
		});

		conditions.addEventListener('click', function (event) {
			var remove = closest(event.target, '.cartwin-cond-remove');
			var chipRemove = closest(event.target, '.cartwin-chip-remove');
			var row;
			var chip;

			if (remove) {
				event.preventDefault();
				row = closest(remove, '.cartwin-condition');
				if (row.parentNode) {
					row.parentNode.removeChild(row);
				}
			} else if (chipRemove) {
				event.preventDefault();
				chip = closest(chipRemove, '.cartwin-chip');
				if (chip && chip.parentNode) {
					chip.parentNode.removeChild(chip);
				}
			}
		});

		byId('cartwin-add-condition').addEventListener('click', function () {
			conditions.insertAdjacentHTML('beforeend', rowTemplate.innerHTML.replace(/CartWinIDX/g, String(rowIndex++)));
			syncRow(conditions.lastElementChild);
		});

		// Product search: type a name, then pick from a short list.
		conditions.addEventListener('input', function (event) {
			var field = event.target;
			var term;

			if (!hasClass(field, 'cartwin-product-search')) {
				return;
			}
			closeSearchMenus(conditions);

			term = field.value.trim();
			if (term.length < 2 || !window.fetch) {
				return;
			}

			window.clearTimeout(searchTimer);
			searchTimer = window.setTimeout(function () {
				var id = ++searchId;
				window
					.fetch(cfg.ajaxUrl + '?action=cartwin_product_search&term=' + encodeURIComponent(term) + '&nonce=' + encodeURIComponent(cfg.nonce || ''), { credentials: 'same-origin' })
					.then(function (response) {
						return response.json();
					})
					.then(
						function (list) {
							if (id !== searchId || !Array.isArray(list) || !list.length) {
								return;
							}
							showSearchMenu(field, list);
						},
						function () {
							// The search is a convenience; ignore a failed request.
						}
					);
			}, 350);
		});

		function closeSearchMenus(root) {
			all('.cartwin-search-menu', root).forEach(function (menu) {
				menu.parentNode.removeChild(menu);
			});
		}

		function showSearchMenu(field, list) {
			var holder = field.parentNode;
			var menu = document.createElement('div');

			menu.className = 'cartwin-search-menu';
			list.forEach(function (item) {
				var link = document.createElement('a');
				link.href = '#';
				link.textContent = item.text;
				link.addEventListener('click', function (event) {
					event.preventDefault();
					addChip(field, item);
					closeSearchMenus(conditions);
					field.value = '';
					field.focus();
				});
				menu.appendChild(link);
			});
			holder.appendChild(menu);
		}

		function addChip(field, item) {
			var row = closest(field, '.cartwin-condition');
			var picked = row.querySelector('.cartwin-picked');
			var chip = document.createElement('span');
			var hidden = document.createElement('input');
			var remove = document.createElement('a');
			var text = document.createElement('span');

			if (picked.querySelector('.cartwin-chip[data-id="' + item.id + '"]')) {
				return;
			}

			// Field names follow the row and the condition type: conditions[N][value_products][].
			hidden.type = 'hidden';
			hidden.name = row.querySelector('.cartwin-cond-type').name.replace(/\[type\]$/, '[value_products][]');
			hidden.value = item.id;

			chip.className = 'cartwin-chip';
			chip.setAttribute('data-id', item.id);
			text.textContent = item.text;
			remove.href = '#';
			remove.className = 'cartwin-chip-remove';
			remove.textContent = '\u00d7';

			chip.appendChild(text);
			chip.appendChild(hidden);
			chip.appendChild(remove);
			picked.appendChild(chip);
		}
	}

	// The "what happens" choice shows only its own options.
	var actionSelect = byId('cartwin_rule_action');
	if (actionSelect) {
		var syncAction = function () {
			all('.cartwin-action-panel').forEach(function (panel) {
				var actions = (panel.getAttribute('data-for') || '').split(/\s+/);
				panel.classList.toggle('cartwin-show', actions.indexOf(actionSelect.value) !== -1);
			});
		};
		actionSelect.addEventListener('change', syncAction);
		syncAction();
	}
})();
