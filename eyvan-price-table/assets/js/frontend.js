(function () {
	"use strict";

	var cfg = window.eptTable || {};
	var modal = null;
	var lastFocus = null;
	var currentColor = "";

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

	function selectedColor() {
		var select = document.querySelector('form.variations_form select[name="attribute_pa_color"]');
		if (select && select.value) {
			return select.value;
		}
		var checked = document.querySelector('form.variations_form input[name="attribute_pa_color"]:checked');
		if (checked && checked.value) {
			return checked.value;
		}
		var swatch = document.querySelector(".variable-item.selected[data-value], .swatch.selected[data-value]");
		if (swatch && swatch.getAttribute("data-value")) {
			return swatch.getAttribute("data-value");
		}
		return currentColor || "";
	}

	function shouldAutoOpen() {
		if (!cfg.isProduct || !cfg.param) {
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
			body.innerHTML = '<tr><td colspan="4" class="ept-empty">' + text + "</td></tr>";
		}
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
		if (sub) {
			if (data.color_label && data.color_matched) {
				sub.textContent = "قیمت‌ها برای رنگ " + data.color_label;
			} else if (data.from_price) {
				sub.textContent = "رنگی انتخاب نشده؛ کمترین قیمت هر کالا نمایش داده شده است.";
			} else {
				sub.textContent = "";
			}
		}
		if (!body) {
			return;
		}
		if (!data.rows || !data.rows.length) {
			body.innerHTML = '<tr><td colspan="4" class="ept-empty">محصولی برای این جدول انتخاب نشده است.</td></tr>';
			return;
		}
		body.innerHTML = data.rows.map(function (row) {
			return "<tr>" +
				"<td>" + escapeHtml(row.name) + "</td>" +
				"<td>" + escapeHtml(row.cash_label) + "</td>" +
				"<td>" + escapeHtml(row.credit_label) + "</td>" +
				"<td>" + escapeHtml(row.install_label) + "</td>" +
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
		var color = selectedColor();
		currentColor = color;
		setBusy("در حال بارگذاری…");
		var url = cfg.rest + productId + (color ? "?color=" + encodeURIComponent(color) : "");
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
		if (!cfg.autoButton || !cfg.buttonHtml) {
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

	function bind() {
		modal = qs("#ept-modal");
		var logo = qs(".ept-logo");
		if (logo && cfg.logo) {
			logo.src = cfg.logo;
		}

		placeButton();

		document.addEventListener("click", function (event) {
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
			if (event.key === "Escape") {
				closeModal();
			}
		});

		if (window.jQuery) {
			window.jQuery(document.body).on("found_variation", "form.variations_form", function (event, variation) {
				if (variation && variation.attributes && variation.attributes.attribute_pa_color) {
					currentColor = variation.attributes.attribute_pa_color;
				}
				if (modal && !modal.hidden) {
					load(cfg.productId);
				}
			});
			window.jQuery(document.body).on("reset_data hide_variation", "form.variations_form", function () {
				currentColor = "";
				if (modal && !modal.hidden) {
					load(cfg.productId);
				}
			});
		}

		if (shouldAutoOpen()) {
			openModal(cfg.productId);
		}
	}

	ready(bind);
})();
