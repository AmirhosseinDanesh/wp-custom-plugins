(function () {
	"use strict";

	var cfg = window.eptTable || {};
	var modal = null;
	var lastFocus = null;
	var currentColor = "";
	var colorLocked = false;
	var currentProductId = 0;
	var lastColors = [];
	var initialExtraHtml = {};

	function ready(fn) {
		if (document.readyState === "loading") {
			document.addEventListener("DOMContentLoaded", fn);
		} else {
			fn();
		}
	}

	function qs(sel, root) {
		return (root || document).querySelector(sel);
	}

	function productForm() {
		var scopes = [
			".elementor-widget-woocommerce-product-add-to-cart",
			".elementor-add-to-cart",
			".product .summary",
			"div.product"
		];
		var i;
		for (i = 0; i < scopes.length; i++) {
			var scope = document.querySelector(scopes[i]);
			var form = scope ? scope.querySelector("form.variations_form") : null;
			if (form) {
				return form;
			}
		}
		return document.querySelector("form.variations_form");
	}

	function selectedColor() {
		var form = productForm();
		var root = form || document;
		var select = root.querySelector('select[name="attribute_pa_color"]');
		if (select && select.value) {
			return select.value;
		}
		var checked = root.querySelector('input[name="attribute_pa_color"]:checked');
		if (checked && checked.value) {
			return checked.value;
		}
		var swatch = root.querySelector(".vi-wpvs-option-wrap-selected[data-attribute_value], .variable-item.selected[data-value], .swatch.selected[data-value]");
		if (swatch) {
			return swatch.getAttribute("data-attribute_value") || swatch.getAttribute("data-value") || "";
		}
		return "";
	}

	function defaultColor(colors) {
		if (!colors || !colors.length) {
			return "";
		}
		var page = selectedColor();
		var i;
		if (page) {
			for (i = 0; i < colors.length; i++) {
				if (chipMatches(page, colors[i])) {
					return colors[i].slug;
				}
			}
		}
		return colors[0].slug || "";
	}

	function activeColor() {
		if (colorLocked && currentColor) {
			return currentColor;
		}
		if (currentColor) {
			return currentColor;
		}
		return selectedColor();
	}

	function normalizeColor(value) {
		var text = String(value == null ? "" : value);
		try {
			text = decodeURIComponent(text);
		} catch (err) {
			text = text.replace(/%[0-9a-f]{2}/gi, function (chunk) {
				try {
					return decodeURIComponent(chunk);
				} catch (inner) {
					return chunk;
				}
			});
		}
		return text.replace(/ي/g, "ی").replace(/ك/g, "ک").trim().toLowerCase();
	}

	function colorsMatch(left, right) {
		var a = normalizeColor(left);
		var b = normalizeColor(right);
		return !!a && a === b;
	}

	function chipMatches(color, item) {
		return colorsMatch(color, item.slug) || colorsMatch(color, item.name);
	}

	function shouldAutoOpen() {
		if (cfg.standalone || !cfg.isProduct || !cfg.param) {
			return false;
		}
		var params = new URLSearchParams(window.location.search);
		if (!params.has(cfg.param)) {
			return false;
		}
		var value = params.get(cfg.param);
		return value === "" || value === String(cfg.value) || value === "1";
	}

	function setBusy(text) {
		var body = qs("#ept-rows");
		if (body) {
			body.innerHTML = '<tr><td colspan="5" class="ept-empty">' + text + "</td></tr>";
		}
	}

	function safeColor(value) {
		var text = String(value || "");
		if (/^#([0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i.test(text)) {
			return text;
		}
		if (/^rgba?\([\d\s.,%]+\)$/i.test(text)) {
			return text;
		}
		return "#d9d4d0";
	}

	function pageSwatchColor(item) {
		var form = productForm();
		if (!form) {
			return "";
		}
		var wraps = form.querySelectorAll(".vi-wpvs-option-wrap[data-attribute_value]");
		var i;
		for (i = 0; i < wraps.length; i++) {
			var value = wraps[i].getAttribute("data-attribute_value") || "";
			var label = wraps[i].getAttribute("data-attribute_label") || "";
			if (!chipMatches(value, item) && !chipMatches(label, item)) {
				continue;
			}
			var dot = wraps[i].querySelector(".vi-wpvs-option-color");
			if (!dot) {
				continue;
			}
			return dot.getAttribute("data-option_color") || "";
		}
		return "";
	}

	function dotStyle(item) {
		var hex = safeColor(pageSwatchColor(item) || item.hex);
		var hex2 = item.hex2 ? safeColor(item.hex2) : "";
		if (hex2 && hex2 !== "#d9d4d0") {
			return "background:linear-gradient(135deg," + hex + " 50%," + hex2 + " 50%)";
		}
		return "background:" + hex;
	}

	function renderFilters(data) {
		var box = qs("#ept-filters");
		if (!box) {
			return;
		}
		lastColors = data && data.colors ? data.colors : [];
		if (!lastColors.length) {
			box.hidden = true;
			box.innerHTML = "";
			return;
		}

		var active = currentColor || defaultColor(lastColors);
		var matched = false;
		lastColors.forEach(function (item) {
			if (chipMatches(active, item)) {
				matched = true;
			}
		});
		if (!matched) {
			active = lastColors[0].slug || "";
		}

		var html = '<span class="ept-filters-label">رنگ</span>';
		lastColors.forEach(function (item) {
			var on = chipMatches(active, item);
			html += '<button type="button" class="ept-chip' + (on ? " is-active" : "") + '" data-ept-color="' + escapeHtml(item.slug) + '" aria-pressed="' + (on ? "true" : "false") + '">';
			html += '<span class="ept-dot" style="' + dotStyle(item) + '" aria-hidden="true"></span>';
			html += escapeHtml(item.name) + "</button>";
		});

		box.innerHTML = html;
		box.hidden = false;
	}

	function priceCell(p) {
		if (!p || p.effective === null || p.effective === undefined || p.effective === "") {
			return "—";
		}
		var prefix = p.from ? "از " : "";
		if (p.on_sale && p.regular_text && p.sale_text) {
			return '<span class="ept-cell-price is-sale"><span class="ept-cell-prefix">' + prefix + '</span><del>' + escapeHtml(p.regular_text) + '</del> <ins>' + escapeHtml(p.sale_text) + "</ins></span>";
		}
		var text = p.text && p.text !== "—" ? p.text : prefix + String(p.effective);
		return '<span class="ept-cell-price">' + escapeHtml(text) + "</span>";
	}

	function render(data) {
		var title = qs("#ept-title");
		var sub = qs("#ept-sub");
		var note = qs("#ept-note em");
		var body = qs("#ept-rows");
		if (title && data.title) {
			title.textContent = data.title;
		}
		if (note && data.footer_note) {
			note.textContent = data.footer_note;
		}
		if (data.color) {
			currentColor = data.color;
		} else if (data.colors && data.colors.length) {
			currentColor = defaultColor(data.colors);
		} else {
			currentColor = "";
		}
		if (sub) {
			if (data.color_label && (data.color_matched || (data.colors && data.colors.length))) {
				sub.textContent = "قیمت‌ها برای رنگ " + data.color_label;
			} else {
				sub.textContent = "";
			}
		}
		renderFilters(data);
		if (!body) {
			return;
		}
		if (!data.rows || !data.rows.length) {
			body.innerHTML = '<tr><td colspan="5" class="ept-empty">محصولی برای این جدول انتخاب نشده است.</td></tr>';
			return;
		}
		body.innerHTML = data.rows.map(function (row) {
			var prices = row.prices || {};
			var cash = prices.cash || { text: row.cash_label };
			var site = prices.site || { text: row.site_label };
			var credit = prices.credit || { text: row.credit_label };
			var install = prices.installment || { text: row.install_label };
			return "<tr>" +
				"<td>" + escapeHtml(row.name) + "</td>" +
				"<td>" + priceCell(cash) + "</td>" +
				"<td>" + priceCell(site) + "</td>" +
				"<td>" + priceCell(credit) + "</td>" +
				"<td>" + priceCell(install) + "</td>" +
				"</tr>";
		}).join("");
	}

	function escapeHtml(value) {
		return String(value == null ? "" : value)
			.replace(/&/g, "&amp;")
			.replace(/</g, "&lt;")
			.replace(/>/g, "&gt;")
			.replace(/"/g, "&quot;");
	}

	function load(productId) {
		currentProductId = productId || currentProductId || cfg.productId;
		var color = activeColor();
		currentColor = color;
		setBusy("در حال بارگذاری…");
		var url = cfg.rest + currentProductId + (color ? "?color=" + encodeURIComponent(color) : "");
		fetch(url, { credentials: "same-origin" })
			.then(function (res) {
				if (!res.ok) {
					throw new Error("bad");
				}
				return res.json();
			})
			.then(render)
			.catch(function () {
				setBusy("جدول قیمت بارگذاری نشد.");
			});
	}

	function openModal(productId) {
		modal = modal || qs("#ept-modal");
		if (!modal) {
			return;
		}
		if (cfg.standalone) {
			load(productId || cfg.productId);
			return;
		}
		colorLocked = false;
		currentColor = selectedColor();
		lastFocus = document.activeElement;
		modal.hidden = false;
		document.body.classList.add("ept-lock");
		var closeBtn = qs(".ept-close", modal);
		if (closeBtn) {
			closeBtn.focus();
		}
		load(productId || cfg.productId);
	}

	function closeModal() {
		if (cfg.standalone) {
			return;
		}
		modal = modal || qs("#ept-modal");
		if (!modal || modal.hidden) {
			return;
		}
		modal.hidden = true;
		document.body.classList.remove("ept-lock");
		if (lastFocus && lastFocus.focus) {
			lastFocus.focus();
		}
		if (shouldAutoOpen() && window.history && window.history.replaceState) {
			var url = new URL(window.location.href);
			url.searchParams.delete(cfg.param);
			window.history.replaceState({}, "", url.pathname + url.search + url.hash);
		}
	}

	function placeButton() {
		if (cfg.standalone || !cfg.autoButton || !cfg.buttonHtml) {
			return;
		}
		if (document.querySelector("[data-ept-open]")) {
			return;
		}
		var host = document.querySelector(".elementor-add-to-cart") || document.querySelector("form.cart");
		if (!host) {
			return;
		}
		var wrap = document.createElement("div");
		wrap.className = "ept-open-wrap";
		wrap.innerHTML = cfg.buttonHtml;
		host.parentNode.insertBefore(wrap, host);
	}

	function currentFormProductId(form) {
		if (!form) {
			return "";
		}
		var input = form.querySelector('input[name="product_id"]');
		if (input && input.value) {
			return String(input.value);
		}
		var attr = form.getAttribute("data-product_id");
		return attr ? String(attr) : "";
	}

	function extraBlocksFor(productId) {
		if (!productId) {
			return [];
		}
		return document.querySelectorAll('.ept-price-extra[data-ept-product="' + String(productId) + '"]');
	}

	function rememberExtraBlocks() {
		var blocks = document.querySelectorAll(".ept-price-extra[data-ept-product]");
		var i;
		for (i = 0; i < blocks.length; i++) {
			var pid = blocks[i].getAttribute("data-ept-product") || "";
			if (pid && !Object.prototype.hasOwnProperty.call(initialExtraHtml, pid)) {
				initialExtraHtml[pid] = blocks[i].innerHTML;
			}
		}
	}

	function updateExtraBlocks(productId, rowsHtml, variationId) {
		var blocks = extraBlocksFor(productId);
		var i;
		for (i = 0; i < blocks.length; i++) {
			var block = blocks[i];
			if (rowsHtml) {
				block.innerHTML = rowsHtml;
				block.hidden = false;
				block.style.display = "";
			} else {
				block.innerHTML = "";
				block.hidden = true;
				block.style.display = "none";
			}
			block.setAttribute("data-ept-variation", variationId ? String(variationId) : "");
		}
	}

	function restoreExtraBlocks(productId) {
		var blocks = extraBlocksFor(productId);
		var key = String(productId || "");
		var i;
		for (i = 0; i < blocks.length; i++) {
			var block = blocks[i];
			if (Object.prototype.hasOwnProperty.call(initialExtraHtml, key)) {
				block.innerHTML = initialExtraHtml[key];
				block.hidden = false;
				block.style.display = "";
			}
			block.setAttribute("data-ept-variation", "0");
		}
	}

	function syncSelectedVariation() {
		var form = productForm();
		if (!form || !window.jQuery) {
			return;
		}
		var pid = currentFormProductId(form);
		if (!pid) {
			return;
		}
		var input = form.querySelector('input[name="variation_id"]');
		var vid = input ? String(input.value || "") : "";
		if (!vid || vid === "0") {
			restoreExtraBlocks(pid);
			return;
		}
		var variations = window.jQuery(form).data("product_variations");
		if (!variations || !variations.length) {
			return;
		}
		var i;
		for (i = 0; i < variations.length; i++) {
			if (variations[i] && String(variations[i].variation_id) === vid) {
				updateExtraBlocks(pid, variations[i].ept_extra_rows || "", vid);
				return;
			}
		}
	}

	function bind() {
		modal = qs("#ept-modal");
		var logo = qs(".ept-logo");
		if (logo && cfg.logo) {
			logo.src = cfg.logo;
		}

		placeButton();
		rememberExtraBlocks();
		window.setTimeout(syncSelectedVariation, 0);
		window.setTimeout(syncSelectedVariation, 300);

		document.addEventListener("click", function (event) {
			var chip = event.target.closest("[data-ept-color]");
			if (chip && modal && modal.contains(chip)) {
				event.preventDefault();
				var next = chip.getAttribute("data-ept-color") || "";
				if (!next) {
					return;
				}
				colorLocked = true;
				currentColor = next;
				load(currentProductId || cfg.productId);
				return;
			}
			var openBtn = event.target.closest("[data-ept-open]");
			if (openBtn) {
				event.preventDefault();
				openModal(openBtn.getAttribute("data-product-id") || cfg.productId);
				return;
			}
			if (event.target.closest("[data-ept-close]")) {
				closeModal();
			}
		});

		document.addEventListener("keydown", function (event) {
			if (event.key === "Escape" && !cfg.standalone) {
				closeModal();
			}
		});

		if (window.jQuery) {
			window.jQuery(document.body).on("found_variation", "form.variations_form", function (event, variation) {
				var form = productForm();
				if (form && event.target !== form) {
					return;
				}
				colorLocked = false;
				if (variation && variation.attributes && variation.attributes.attribute_pa_color) {
					currentColor = variation.attributes.attribute_pa_color;
				} else {
					currentColor = selectedColor();
				}
				var pid = variation && variation.ept_product_id ? String(variation.ept_product_id) : currentFormProductId(form);
				var rows = variation && variation.ept_extra_rows ? variation.ept_extra_rows : "";
				var vid = variation && variation.ept_variation_id ? variation.ept_variation_id : "";
				updateExtraBlocks(pid, rows, vid);
				if (modal && !modal.hidden) {
					load(currentProductId || cfg.productId);
				}
			});
			window.jQuery(document.body).on("reset_data hide_variation", "form.variations_form", function (event) {
				var form = productForm();
				if (form && event.target !== form) {
					return;
				}
				colorLocked = false;
				currentColor = defaultColor(lastColors);
				restoreExtraBlocks(currentFormProductId(form));
				if (modal && !modal.hidden) {
					load(currentProductId || cfg.productId);
				}
			});
		}

		if (cfg.standalone) {
			if (modal) {
				modal.hidden = false;
			}
			document.body.classList.add("ept-lock");
			load(cfg.productId);
		} else if (shouldAutoOpen()) {
			openModal(cfg.productId);
		}
	}

	ready(bind);
})();
