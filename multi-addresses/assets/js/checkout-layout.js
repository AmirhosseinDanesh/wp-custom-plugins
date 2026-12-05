/**
 * Reorder billing fields by Multi Addresses priorities, then apply half/full widths.
 * Avoids stealing focus: never move a focused row; only touch DOM when order/styles differ.
 */
(function () {
	'use strict';

	var cfg = window.maLayout || {};
	var fields = cfg.fields || {};
	var busy = false;
	var timer = null;

	function setImportant(el, prop, value) {
		if (!el || !el.style) {
			return;
		}
		if (el.style.getPropertyValue(prop) === value && el.style.getPropertyPriority(prop) === 'important') {
			return;
		}
		el.style.setProperty(prop, value, 'important');
	}

	function rowOf(input) {
		if (!input) {
			return null;
		}
		return input.closest('.form-row') || input.closest('p.form-row');
	}

	function sortedKeys() {
		return Object.keys(fields).sort(function (a, b) {
			return (fields[a].priority || 0) - (fields[b].priority || 0);
		});
	}

	function findWrappers() {
		var list = [];
		document
			.querySelectorAll(
				'.woocommerce-billing-fields__field-wrapper, .woocommerce-billing-fields'
			)
			.forEach(function (el) {
				var wrap = el.classList.contains('woocommerce-billing-fields__field-wrapper')
					? el
					: el.querySelector('.woocommerce-billing-fields__field-wrapper');
				if (wrap && list.indexOf(wrap) === -1) {
					list.push(wrap);
				}
			});
		return list;
	}

	function focusInsideBilling() {
		var el = document.activeElement;
		if (!el || (el.tagName !== 'INPUT' && el.tagName !== 'SELECT' && el.tagName !== 'TEXTAREA')) {
			return false;
		}
		var billing = document.querySelector('.woocommerce-billing-fields');
		return !!(billing && billing.contains(el));
	}

	/**
	 * Move each known billing row into settings order — only if out of place.
	 */
	function reorderRows() {
		if (focusInsideBilling()) {
			return;
		}

		var keys = sortedKeys();
		findWrappers().forEach(function (wrap) {
			var nextIndex = 0;
			keys.forEach(function (key) {
				var meta = fields[key];
				if (!meta || !meta.enabled) {
					return;
				}
				var row = rowOf(document.getElementById(key));
				if (!row) {
					return;
				}
				if (!wrap.contains(row)) {
					var billing = document.querySelector('.woocommerce-billing-fields');
					if (!billing || !billing.contains(row)) {
						return;
					}
				}

				var current = wrap.children[nextIndex];
				if (current !== row) {
					wrap.insertBefore(row, current || null);
				}
				nextIndex += 1;
			});
		});
	}

	function ensureClass(row, names) {
		var i;
		for (i = 0; i < names.length; i++) {
			if (!row.classList.contains(names[i])) {
				row.classList.add(names[i]);
			}
		}
	}

	function stripClass(row, names) {
		var i;
		for (i = 0; i < names.length; i++) {
			if (row.classList.contains(names[i])) {
				row.classList.remove(names[i]);
			}
		}
	}

	/**
	 * Assign first/last/wide from consecutive visible fields in current DOM order.
	 */
	function applyClassesAndStyles() {
		var narrow = window.matchMedia && window.matchMedia('(max-width: 768px)').matches;
		var halfToggle = false;

		findWrappers().forEach(function (wrap) {
			setImportant(wrap, 'display', 'flex');
			setImportant(wrap, 'flex-wrap', 'wrap');
			setImportant(wrap, 'align-items', 'flex-start');
			setImportant(wrap, 'gap', '12px 3%');
			setImportant(wrap, 'width', '100%');
		});

		sortedKeys().forEach(function (key) {
			var meta = fields[key] || {};
			if (!meta.enabled) {
				return;
			}

			var row = rowOf(document.getElementById(key));
			if (!row) {
				return;
			}

			if (meta.hidden) {
				stripClass(row, ['form-row-first', 'form-row-last', 'ma-col-half']);
				ensureClass(row, ['form-row-wide', 'ma-col-full', 'ma-field--hidden']);
				setImportant(row, 'display', 'none');
				return;
			}

			if (row.classList.contains('ma-field--hidden')) {
				row.classList.remove('ma-field--hidden');
			}
			if (row.style.getPropertyValue('display') === 'none') {
				row.style.removeProperty('display');
			}

			setImportant(row, 'float', 'none');
			setImportant(row, 'clear', 'none');
			setImportant(row, 'box-sizing', 'border-box');
			setImportant(row, 'margin-left', '0px');
			setImportant(row, 'margin-right', '0px');

			var wantHalf = meta.width === 'half' && !narrow;
			if (wantHalf) {
				stripClass(row, ['form-row-wide', 'ma-col-full', halfToggle ? 'form-row-first' : 'form-row-last']);
				ensureClass(row, [halfToggle ? 'form-row-last' : 'form-row-first', 'ma-col-half']);
				setImportant(row, 'width', '48.5%');
				setImportant(row, 'max-width', '48.5%');
				setImportant(row, 'flex', '0 0 48.5%');
				halfToggle = !halfToggle;
			} else {
				stripClass(row, ['form-row-first', 'form-row-last', 'ma-col-half']);
				ensureClass(row, ['form-row-wide', 'ma-col-full']);
				setImportant(row, 'width', '100%');
				setImportant(row, 'max-width', '100%');
				setImportant(row, 'flex', '0 0 100%');
				halfToggle = false;
			}
		});
	}

	function run() {
		if (busy || focusInsideBilling()) {
			return;
		}
		busy = true;
		try {
			reorderRows();
			applyClassesAndStyles();
		} finally {
			window.setTimeout(function () {
				busy = false;
			}, 80);
		}
	}

	function schedule() {
		run();
		window.setTimeout(run, 60);
		window.setTimeout(run, 300);
		window.setTimeout(run, 900);
		window.setTimeout(run, 2000);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', schedule);
	} else {
		schedule();
	}
	window.addEventListener('load', schedule);
	window.addEventListener('resize', function () {
		window.setTimeout(run, 40);
	});

	if (typeof jQuery !== 'undefined') {
		jQuery(function ($) {
			$(document.body).on(
				'updated_checkout updated_wc_div country_to_state_changed init_checkout payment_method_selected',
				function () {
					schedule();
				}
			);
		});
	}

	function watch() {
		var target =
			document.querySelector('.woocommerce-billing-fields') ||
			document.querySelector('form.checkout');
		if (!target || typeof MutationObserver === 'undefined') {
			return;
		}
		var obs = new MutationObserver(function () {
			if (busy || focusInsideBilling()) {
				return;
			}
			if (timer) {
				window.clearTimeout(timer);
			}
			timer = window.setTimeout(run, 80);
		});
		// Only childList — observing style/class caused a loop that stole input focus.
		obs.observe(target, {
			childList: true,
			subtree: true,
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', watch);
	} else {
		watch();
	}
})();
