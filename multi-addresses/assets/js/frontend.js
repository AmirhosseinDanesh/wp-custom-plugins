(function () {
	'use strict';

	if (typeof maData === 'undefined') {
		return;
	}

	var root =
		document.getElementById('ma-checkout-addresses') ||
		document.getElementById('ma-account-addresses');

	if (!root) {
		return;
	}

	// Force site font onto plugin UI (themes often set font only on body/content wrappers).
	(function applySiteFont() {
		var sample = document.body || document.documentElement;
		var family = window.getComputedStyle(sample).fontFamily;
		if (!family) {
			return;
		}
		root.style.fontFamily = family;
		var modal = document.getElementById('ma-address-modal');
		if (modal) {
			modal.style.fontFamily = family;
		}
	})();

	var state = {
		addresses: Array.isArray(maData.addresses) ? maData.addresses.slice() : [],
		defaultId: maData.defaultId || '',
		editingId: '',
	};

	var modal = document.getElementById('ma-address-modal');
	var modalFields = document.getElementById('ma-modal-fields');
	var modalTitle = document.getElementById('ma-modal-title');
	var selectedInput = document.getElementById('ma_selected_address');
	var i18n = maData.i18n || {};

	function byId(id) {
		for (var i = 0; i < state.addresses.length; i++) {
			if (String(state.addresses[i].id) === String(id)) {
				return state.addresses[i];
			}
		}
		return null;
	}

	function ajax(action, data) {
		var body = new FormData();
		body.append('action', action);
		body.append('nonce', maData.nonce);

		Object.keys(data || {}).forEach(function (key) {
			var val = data[key];
			if (val && typeof val === 'object' && !Array.isArray(val)) {
				Object.keys(val).forEach(function (sub) {
					body.append(key + '[' + sub + ']', val[sub] == null ? '' : val[sub]);
				});
			} else {
				body.append(key, val == null ? '' : val);
			}
		});

		return fetch(maData.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: body,
		}).then(function (res) {
			return res.json();
		});
	}

	function setFieldValue(el, value) {
		if (!el) {
			return;
		}
		el.value = value == null ? '' : value;

		if (typeof jQuery !== 'undefined') {
			var $el = jQuery(el);
			$el.val(el.value).trigger('change');
			if ($el.hasClass('select2-hidden-accessible')) {
				$el.trigger('change.select2');
			}
		} else {
			var evt = document.createEvent('HTMLEvents');
			evt.initEvent('change', true, false);
			el.dispatchEvent(evt);
		}
	}

	function setCheckoutFields(address) {
		if (!maData.isCheckout || !address) {
			return;
		}

		var countryEl = document.getElementById('billing_country');
		var stateEl = document.getElementById('billing_state');
		var countryVal = address.country == null ? '' : address.country;
		var stateVal = address.state == null ? '' : address.state;

		setFieldValue(countryEl, countryVal);

		window.setTimeout(function () {
			setFieldValue(stateEl, stateVal);

			Object.keys(maData.fields || {}).forEach(function (billingKey) {
				if (billingKey === 'billing_country' || billingKey === 'billing_state') {
					return;
				}
				var short = billingKey.replace(/^billing_/, '');
				setFieldValue(document.getElementById(billingKey), address[short]);
			});

			if (selectedInput) {
				selectedInput.value = address.id || 'new';
			}

			if (typeof jQuery !== 'undefined') {
				jQuery(document.body).trigger('update_checkout');
			}
		}, 30);
	}

	function markSelected(id) {
		state.defaultId = String(id || '');
		root.querySelectorAll('.ma-card--address').forEach(function (card) {
			var active = String(card.getAttribute('data-ma-id')) === state.defaultId;
			card.classList.toggle('is-selected', active);
			var radio = card.querySelector('input[type="radio"]');
			if (radio) {
				radio.checked = active;
			}
			var text = card.querySelector('.ma-card__radio-text, .ma-card__radio span:last-child');
			if (text && maData.isCheckout) {
				text.textContent = active ? i18n.sendingHere : i18n.sendHere;
			}
		});
		if (selectedInput) {
			selectedInput.value = state.defaultId || 'new';
		}
	}

	function sortedFieldKeys() {
		return Object.keys(maData.fields || {}).sort(function (a, b) {
			return (maData.fields[a].priority || 0) - (maData.fields[b].priority || 0);
		});
	}

	function currentCountryFromModal() {
		var countryInput = modalFields.querySelector('[name="country"]');
		if (countryInput && countryInput.value) {
			return countryInput.value;
		}
		return maData.defaultCountry || 'IR';
	}

	function getStatesForCountry(country) {
		var map = maData.states || {};
		if (map[country] && typeof map[country] === 'object') {
			return map[country];
		}
		return null;
	}

	function buildStateControl(selected) {
		var country = currentCountryFromModal();
		var checkoutState = document.getElementById('billing_state');

		// Prefer cloning the live checkout state field (matches Persian province plugins).
		if (checkoutState && checkoutState.tagName === 'SELECT' && checkoutState.options.length > 1) {
			var cloned = checkoutState.cloneNode(true);
			cloned.removeAttribute('id');
			cloned.name = 'state';
			cloned.className = '';
			cloned.value = selected || '';
			Array.prototype.forEach.call(cloned.options, function (opt) {
				opt.selected = opt.value === (selected || '');
			});
			return cloned;
		}

		var states = getStatesForCountry(country);
		if (states) {
			var select = document.createElement('select');
			select.name = 'state';
			var empty = document.createElement('option');
			empty.value = '';
			empty.textContent = i18n.selectState || '—';
			select.appendChild(empty);

			Object.keys(states).forEach(function (code) {
				var opt = document.createElement('option');
				opt.value = code;
				opt.textContent = states[code];
				if (String(code) === String(selected) || String(states[code]) === String(selected)) {
					opt.selected = true;
				}
				select.appendChild(opt);
			});
			return select;
		}

		var input = document.createElement('input');
		input.type = 'text';
		input.name = 'state';
		input.value = selected || '';
		return input;
	}

	function refreshStateField() {
		var wrap = modalFields.querySelector('.ma-field--state');
		if (!wrap) {
			return;
		}
		var current = wrap.querySelector('[name="state"]');
		var selected = current ? current.value : '';
		var label = wrap.querySelector('label');
		wrap.innerHTML = '';
		if (label) {
			wrap.appendChild(label);
		}
		wrap.appendChild(buildStateControl(selected));
	}

	function openModal(address) {
		state.editingId = address && address.id ? String(address.id) : '';
		modalTitle.textContent = state.editingId ? i18n.editTitle : i18n.addTitle;
		modalFields.innerHTML = '';

		var labelWrap = document.createElement('div');
		labelWrap.className = 'ma-field ma-field--full';
		labelWrap.innerHTML =
			'<label>عنوان آدرس <span class="required">*</span></label>' +
			'<input type="text" name="label" value="' +
			escapeAttr(address && address.label ? address.label : '') +
			'" placeholder="خانه، دفتر، ..." />';
		modalFields.appendChild(labelWrap);

		sortedFieldKeys().forEach(function (billingKey) {
			var cfg = maData.fields[billingKey];
			var short = billingKey.replace(/^billing_/, '');
			var val = address && address[short] != null ? address[short] : '';

			if (cfg.hidden) {
				if (short === 'country' && !val) {
					val = maData.defaultCountry || 'IR';
				}
				var hidden = document.createElement('input');
				hidden.type = 'hidden';
				hidden.name = short;
				hidden.value = val;
				modalFields.appendChild(hidden);
				return;
			}

			var wrap = document.createElement('div');
			var widthClass = cfg.width === 'half' ? 'ma-field--half' : 'ma-field--full';
			wrap.className = 'ma-field ' + widthClass;
			if (short === 'state') {
				wrap.className += ' ma-field--state';
			}
			if (cfg.class) {
				wrap.className += ' ' + cfg.class;
			}

			var req = cfg.required ? ' <span class="required">*</span>' : '';
			var label = document.createElement('label');
			label.innerHTML = escapeHtml(cfg.label || short) + req;
			wrap.appendChild(label);

			if (short === 'state' || cfg.type === 'state') {
				wrap.appendChild(buildStateControl(val));
			} else if (short === 'country' || cfg.type === 'country') {
				var countrySelect = document.createElement('select');
				countrySelect.name = 'country';
				var countries = Object.keys(maData.states || {});
				if (!countries.length) {
					countries = [maData.defaultCountry || 'IR'];
				}
				// Keep at least default country option.
				if (countries.indexOf(maData.defaultCountry || 'IR') === -1) {
					countries.unshift(maData.defaultCountry || 'IR');
				}
				var unique = {};
				countries.forEach(function (code) {
					if (unique[code]) {
						return;
					}
					unique[code] = true;
					var opt = document.createElement('option');
					opt.value = code;
					opt.textContent = code;
					if (String(code) === String(val || maData.defaultCountry || 'IR')) {
						opt.selected = true;
					}
					countrySelect.appendChild(opt);
				});
				countrySelect.addEventListener('change', refreshStateField);
				wrap.appendChild(countrySelect);
			} else {
				var type = cfg.type === 'tel' || cfg.type === 'email' ? cfg.type : 'text';
				var input = document.createElement('input');
				input.type = type;
				input.name = short;
				input.value = val;
				input.placeholder = cfg.placeholder || '';
				wrap.appendChild(input);
			}

			modalFields.appendChild(wrap);
		});

		var defWrap = document.createElement('div');
		defWrap.className = 'ma-field ma-field--full';
		var checked =
			!state.editingId || String(state.defaultId) === state.editingId ? ' checked' : '';
		defWrap.innerHTML =
			'<label class="ma-field__check">' +
			'<input type="checkbox" name="is_default" value="1"' +
			checked +
			' />' +
			'<span>تنظیم به‌عنوان پیش‌فرض</span>' +
			'</label>';
		modalFields.appendChild(defWrap);

		modal.hidden = false;
	}

	function closeModal() {
		modal.hidden = true;
		state.editingId = '';
	}

	function collectModal() {
		var data = { id: state.editingId };
		modalFields.querySelectorAll('input, select, textarea').forEach(function (el) {
			if (!el.name) {
				return;
			}
			if (el.type === 'checkbox') {
				data[el.name] = el.checked ? 1 : 0;
			} else {
				data[el.name] = el.value;
			}
		});
		return data;
	}

	function rebuildCards() {
		window.location.reload();
	}

	function escapeHtml(str) {
		return String(str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function escapeAttr(str) {
		return escapeHtml(str).replace(/'/g, '&#39;');
	}

	root.addEventListener('click', function (e) {
		var addBtn = e.target.closest('#ma-add-address');
		if (addBtn) {
			e.preventDefault();
			if (maData.isCheckout && selectedInput) {
				selectedInput.value = 'new';
				markSelected('');
			}
			openModal(null);
			return;
		}

		var editBtn = e.target.closest('[data-ma-edit]');
		if (editBtn) {
			e.preventDefault();
			e.stopPropagation();
			openModal(byId(editBtn.getAttribute('data-ma-edit')));
			return;
		}

		var delBtn = e.target.closest('[data-ma-delete]');
		if (delBtn) {
			e.preventDefault();
			e.stopPropagation();
			if (!window.confirm(i18n.confirmDelete || 'Delete?')) {
				return;
			}
			ajax('ma_delete_address', { id: delBtn.getAttribute('data-ma-delete') }).then(function (json) {
				if (!json || !json.success) {
					window.alert((json && json.data && json.data.message) || i18n.error);
					return;
				}
				rebuildCards();
			});
			return;
		}

		var card = e.target.closest('.ma-card--address');
		if (card && maData.isCheckout && !e.target.closest('.ma-card__actions')) {
			var id = card.getAttribute('data-ma-id');
			var address = byId(id);
			markSelected(id);
			setCheckoutFields(address);
			ajax('ma_set_default_address', { id: id });
		}
	});

	root.addEventListener('change', function (e) {
		if (e.target.matches('[data-ma-default], input[name="ma_address_radio"]')) {
			var id = e.target.value;
			var address = byId(id);
			markSelected(id);
			if (maData.isCheckout) {
				setCheckoutFields(address);
			}
			ajax('ma_set_default_address', { id: id }).then(function (json) {
				if (!json || !json.success) {
					window.alert((json && json.data && json.data.message) || i18n.error);
				}
			});
		}
	});

	document.getElementById('ma-modal-close').addEventListener('click', closeModal);
	document.getElementById('ma-modal-cancel').addEventListener('click', closeModal);
	modal.addEventListener('click', function (e) {
		if (e.target === modal) {
			closeModal();
		}
	});

	document.getElementById('ma-modal-save').addEventListener('click', function () {
		var btn = this;
		if (btn.disabled) {
			return;
		}

		var payload = collectModal();
		var originalText = btn.textContent;
		btn.disabled = true;
		btn.classList.add('is-loading');
		btn.textContent = i18n.saving || 'در حال ذخیره...';

		function restoreBtn() {
			btn.disabled = false;
			btn.classList.remove('is-loading');
			btn.textContent = originalText;
		}

		ajax('ma_save_address', { address: payload })
			.then(function (json) {
				if (!json || !json.success) {
					restoreBtn();
					window.alert((json && json.data && json.data.message) || i18n.error);
					return;
				}
				// Stay in loading until reload finishes.
				closeModal();
				if (maData.isCheckout && json.data && json.data.address) {
					state.addresses = json.data.addresses || state.addresses;
					markSelected(json.data.address.id);
					setCheckoutFields(json.data.address);
				}
				rebuildCards();
			})
			.catch(function () {
				restoreBtn();
				window.alert(i18n.error);
			});
	});

	if (maData.isCheckout && state.defaultId) {
		var initial = byId(state.defaultId);
		if (initial) {
			markSelected(state.defaultId);
			setCheckoutFields(initial);
		}
	}
})();
