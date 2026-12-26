(function ($) {
	"use strict";

	var cfg = window.eptBulkEdit || {};
	var FIELDS = [
		"site_regular",
		"site_sale",
		"cash_regular",
		"cash_sale",
		"credit_regular",
		"credit_sale",
		"installment_regular",
		"installment_sale"
	];
	var TYPE_PAIRS = [
		{ name: "site", regular: "site_regular", sale: "site_sale" },
		{ name: "cash", regular: "cash_regular", sale: "cash_sale" },
		{ name: "credit", regular: "credit_regular", sale: "credit_sale" },
		{ name: "installment", regular: "installment_regular", sale: "installment_sale" }
	];

	var state = {
		page: 1,
		pages: 1,
		total: 0,
		perPage: 20,
		loading: false,
		saving: false
	};

	var decimals = parseInt(cfg.decimals, 10);
	if (isNaN(decimals) || decimals < 0) {
		decimals = 0;
	}

	function esc(value) {
		return String(value === null || typeof value === "undefined" ? "" : value)
			.replace(/&/g, "&amp;")
			.replace(/</g, "&lt;")
			.replace(/>/g, "&gt;")
			.replace(/"/g, "&quot;")
			.replace(/'/g, "&#039;");
	}

	function faDigits(value) {
		var map = { "0": "۰", "1": "۱", "2": "۲", "3": "۳", "4": "۴", "5": "۵", "6": "۶", "7": "۷", "8": "۸", "9": "۹" };
		return String(value).replace(/[0-9]/g, function (d) {
			return map[d];
		});
	}

	function normalizeDigits(raw) {
		return String(raw === null || typeof raw === "undefined" ? "" : raw)
			.replace(/[۰-۹]/g, function (ch) {
				return String("۰۱۲۳۴۵۶۷۸۹".indexOf(ch));
			})
			.replace(/[٠-٩]/g, function (ch) {
				return String("٠١٢٣٤٥٦٧٨٩".indexOf(ch));
			});
	}

	/**
	 * Parse a price input. Empty -> null, invalid -> NaN.
	 */
	function parseNum(raw) {
		var text = normalizeDigits(raw).trim();
		if (text === "") {
			return null;
		}
		text = text
			.replace(/[٬،,\s\u00a0]/g, "")
			.replace(/٫/g, ".");
		if (!/^\d+(?:\.\d+)?$/.test(text)) {
			return NaN;
		}
		return parseFloat(text);
	}

	function roundTo(value, places) {
		var factor = Math.pow(10, places);
		return Math.round(value * factor) / factor;
	}

	function numberToInput(value) {
		var rounded = roundTo(value, decimals);
		var text = decimals > 0 ? rounded.toFixed(decimals) : String(Math.round(rounded));
		if (text.indexOf(".") !== -1) {
			text = text.replace(/0+$/, "").replace(/\.$/, "");
		}
		return text;
	}

	function getNotice() {
		return document.getElementById("ept-be-notice");
	}

	function showNotice(message, type) {
		var box = getNotice();
		if (!box) {
			return;
		}
		box.textContent = message || "";
		box.className = "ept-be-notice" + (message ? " is-visible is-" + (type || "info") : "");
	}

	function rowById(id) {
		return document.querySelector('#ept-be-tbody tr[data-id="' + String(id) + '"]');
	}

	function inputFor(id, field) {
		var row = rowById(id);
		if (!row) {
			return null;
		}
		return row.querySelector('.ept-be-input[data-field="' + field + '"]');
	}

	function fieldErrorEl(id, field) {
		var row = rowById(id);
		if (!row) {
			return null;
		}
		return row.querySelector('.ept-be-field-error[data-error-for="' + field + '"]');
	}

	function setFieldError(id, field, message) {
		var input = inputFor(id, field);
		var holder = fieldErrorEl(id, field);
		if (input) {
			if (message) {
				input.classList.add("is-error");
			} else {
				input.classList.remove("is-error");
			}
		}
		if (holder) {
			holder.textContent = message || "";
		}
	}

	function setRowStatus(id, message, type) {
		var row = rowById(id);
		if (!row) {
			return;
		}
		var cell = row.querySelector(".ept-be-row-status");
		if (!cell) {
			return;
		}
		cell.textContent = message || "";
		cell.className = "ept-be-row-status" + (message ? " is-" + (type || "info") : "");
	}

	function formatUpdated(iso) {
		if (!iso) {
			return "—";
		}
		var date = new Date(iso);
		if (isNaN(date.getTime())) {
			return iso;
		}
		function pad(n) {
			return n < 10 ? "0" + n : String(n);
		}
		return (
			faDigits(date.getFullYear() + "/" + pad(date.getMonth() + 1) + "/" + pad(date.getDate())) +
			" " +
			faDigits(pad(date.getHours()) + ":" + pad(date.getMinutes()))
		);
	}

	function discountForType(row, type) {
		var reg = parseNum((inputFor(row.dataset.id, type.regular) || {}).value);
		var sale = parseNum((inputFor(row.dataset.id, type.sale) || {}).value);
		if (reg === null || sale === null || isNaN(reg) || isNaN(sale) || reg <= 0 || sale <= 0 || sale >= reg) {
			return null;
		}
		var pct = ((reg - sale) / reg) * 100;
		pct = Math.round(pct * 10) / 10;
		return pct;
	}

	function updateDiscountCell(row) {
		var cell = row.querySelector(".ept-be-discount");
		if (!cell) {
			return;
		}
		var parts = [];
		var labels = { site: "سایت", cash: "نقدی", credit: "اعتباری", installment: "اقساطی" };
		TYPE_PAIRS.forEach(function (pair) {
			var pct = discountForType(row, pair);
			if (pct !== null) {
				parts.push(labels[pair.name] + ": " + faDigits(pct) + "٪");
			}
		});
		cell.textContent = parts.length ? parts.join(" / ") : "—";
	}

	function refreshRowDirty(row) {
		row.querySelectorAll(".ept-be-input").forEach(function (input) {
			var original = input.getAttribute("data-original") || "";
			if (input.value.trim() !== original) {
				input.classList.add("is-dirty");
			} else {
				input.classList.remove("is-dirty");
			}
		});
		updateDiscountCell(row);
	}

	function refreshDirtyState() {
		var count = 0;
		document.querySelectorAll("#ept-be-tbody .ept-be-input").forEach(function (input) {
			var original = input.getAttribute("data-original") || "";
			if (input.value.trim() !== original) {
				count++;
			}
		});
		var unsaved = document.getElementById("ept-be-unsaved");
		var saveBtn = document.getElementById("ept-be-save");
		if (unsaved) {
			unsaved.textContent = count ? faDigits(count) + " تغییر ذخیره‌نشده" : "بدون تغییر ذخیره‌نشده";
			unsaved.classList.toggle("has-changes", count > 0);
		}
		if (saveBtn) {
			saveBtn.disabled = count === 0 || state.saving;
		}
		return count;
	}

	function hasUnsaved() {
		return refreshDirtyState() > 0;
	}

	function confirmDiscard() {
		if (!hasUnsaved()) {
			return true;
		}
		return window.confirm("تغییرات ذخیره‌نشده از بین می‌رود. ادامه می‌دهید؟");
	}

	function renderRows(items) {
		var tbody = document.getElementById("ept-be-tbody");
		if (!tbody) {
			return;
		}
		if (!items || !items.length) {
			tbody.innerHTML = '<tr><td colspan="14" class="ept-be-empty">محصولی با این فیلترها پیدا نشد.</td></tr>';
			return;
		}
		var variationCounts = {};
		items.forEach(function (item) {
			if (item.type === "variation" && item.parent_id) {
				variationCounts[item.parent_id] = (variationCounts[item.parent_id] || 0) + 1;
			}
		});

		var html = "";
		var currentParent = 0;

		items.forEach(function (item) {
			var prices = item.prices || {};
			var isVariation = item.type === "variation" && item.parent_id;
			var parent = item.parent || null;

			if (isVariation) {
				if (currentParent !== item.parent_id) {
					currentParent = item.parent_id;
					var count = variationCounts[item.parent_id] || 0;
					html += '<tr class="ept-be-parent-row" data-parent-id="' + esc(item.parent_id) + '">';
					html += '<td class="ept-be-col-check"></td>';
					html += "<td>";
					if (parent && parent.edit_url) {
						html += '<a class="ept-be-name" href="' + esc(parent.edit_url) + '" target="_blank" rel="noopener">' + esc(parent.name || item.name) + "</a>";
					} else {
						html += '<span class="ept-be-name">' + esc((parent && parent.name) || item.name) + "</span>";
					}
					html += ' <span class="ept-be-badge ept-be-badge-parent">محصول متغیر / والد</span>';
					html += '<div class="ept-be-id">#' + esc(item.parent_id) + "</div>";
					html += "</td>";
					html += '<td dir="ltr">' + esc((parent && parent.sku) || "—") + "</td>";
					html += '<td colspan="11" class="ept-be-parent-hint">' + faDigits(count) + " تنوع — قیمت‌ها روی ردیف‌های فرزند زیر ذخیره می‌شوند.</td>";
					html += "</tr>";
				}
			} else {
				currentParent = 0;
			}

			html += '<tr data-id="' + esc(item.id) + '" data-type="' + esc(item.type) + '"' + (isVariation ? ' class="ept-be-child-row"' : "") + ">";
			html += '<td class="ept-be-col-check"><input type="checkbox" class="ept-be-row-check" value="' + esc(item.id) + '"></td>';
			html += "<td>";
			if (isVariation) {
				html += '<div class="ept-be-child-title"><span class="ept-be-tree">↳</span> ';
				if (item.edit_url) {
					html += '<a class="ept-be-name" href="' + esc(item.edit_url) + '" target="_blank" rel="noopener">' + esc(item.variation || "تنوع") + "</a>";
				} else {
					html += '<span class="ept-be-name">' + esc(item.variation || "تنوع") + "</span>";
				}
				html += ' <span class="ept-be-badge ept-be-badge-child">فرزند</span></div>';
				html += '<div class="ept-be-variation">' + esc(item.name) + "</div>";
				html += '<div class="ept-be-id">#' + esc(item.id) + "</div>";
			} else {
				if (item.edit_url) {
					html += '<a class="ept-be-name" href="' + esc(item.edit_url) + '" target="_blank" rel="noopener">' + esc(item.name) + "</a>";
				} else {
					html += '<span class="ept-be-name">' + esc(item.name) + "</span>";
				}
				html += ' <span class="ept-be-badge ept-be-badge-simple">ساده</span>';
				html += '<div class="ept-be-id">#' + esc(item.id) + "</div>";
			}
			html += "</td>";
			html += '<td dir="ltr">' + esc(item.sku || "—") + "</td>";

			FIELDS.forEach(function (field) {
				var value = typeof prices[field] !== "undefined" ? prices[field] : "";
				html += '<td class="ept-be-price-cell">';
				html +=
					'<input type="text" class="ept-be-input" dir="ltr" inputmode="decimal" autocomplete="off" ' +
					'data-id="' + esc(item.id) + '" data-field="' + esc(field) + '" ' +
					'data-original="' + esc(value) + '" value="' + esc(value) + '">';
				html += '<div class="ept-be-field-error" data-error-for="' + esc(field) + '"></div>';
				html += "</td>";
			});

			html += '<td class="ept-be-discount">—</td>';
			html += '<td class="ept-be-updated">' + esc(formatUpdated(item.updated_at)) + "</td>";
			html += '<td class="ept-be-row-status"></td>';
			html += "</tr>";
		});
		tbody.innerHTML = html;
		tbody.querySelectorAll("tr").forEach(function (row) {
			refreshRowDirty(row);
		});
		refreshDirtyState();
	}

	function renderMeta(meta) {
		var metaEl = document.getElementById("ept-be-meta");
		if (!metaEl) {
			return;
		}
		var perOptions = [20, 50, 100, 200]
			.map(function (n) {
				return '<option value="' + n + '"' + (n === state.perPage ? " selected" : "") + ">" + faDigits(n) + " تایی</option>";
			})
			.join("");
		var shown = meta.items ? meta.items.length : 0;
		metaEl.innerHTML =
			'<div class="ept-be-meta-count">' +
			faDigits(meta.total) +
			" محصول پیدا شد — نمایش " +
			faDigits(shown) +
			" ردیف در صفحهٔ " +
			faDigits(meta.page) +
			" از " +
			faDigits(meta.pages) +
			"</div>" +
			'<label class="ept-be-perpage">تعداد در صفحه: <select id="ept-be-perpage">' +
			perOptions +
			"</select></label>";
	}

	function renderPagination(meta) {
		var box = document.getElementById("ept-be-pagination");
		if (!box) {
			return;
		}
		var html = "";
		html += '<button type="button" class="button" data-page="prev"' + (meta.has_prev ? "" : " disabled") + ">صفحهٔ قبل</button>";
		html += "<span>صفحهٔ " + faDigits(meta.page) + " از " + faDigits(meta.pages) + "</span>";
		html += '<button type="button" class="button" data-page="next"' + (meta.has_next ? "" : " disabled") + ">صفحهٔ بعد</button>";
		box.innerHTML = html;
	}

	function buildParams() {
		var params = new URLSearchParams();
		params.set("page", String(state.page));
		params.set("per_page", String(state.perPage));

		var form = document.getElementById("ept-be-filters");
		if (!form) {
			return params;
		}

		var search = form.querySelector('[name="search"]');
		if (search && search.value.trim() !== "") {
			params.set("search", search.value.trim());
		}
		var type = form.querySelector('[name="type"]');
		if (type && type.value) {
			params.set("type", type.value);
		}
		var status = form.querySelector('[name="status"]');
		if (status && status.value) {
			params.set("status", status.value);
		}

		form.querySelectorAll("select[multiple]").forEach(function (select) {
			var name = select.getAttribute("name") || "";
			name = name.replace(/\[\]$/, "");
			Array.prototype.forEach.call(select.selectedOptions, function (option) {
				params.append(name + "[]", option.value);
			});
		});

		return params;
	}

	function fetchList() {
		if (state.loading) {
			return;
		}
		state.loading = true;
		showNotice("", "");
		var tbody = document.getElementById("ept-be-tbody");
		if (tbody) {
			tbody.innerHTML = '<tr><td colspan="14" class="ept-be-empty">در حال بارگذاری…</td></tr>';
		}
		var checkAll = document.getElementById("ept-be-check-all");
		if (checkAll) {
			checkAll.checked = false;
		}

		var params = buildParams();
		var url = (cfg.restBase || "").replace(/\/$/, "") + "/products?" + params.toString();

		window
			.fetch(url, {
				method: "GET",
				credentials: "same-origin",
				headers: {
					"X-WP-Nonce": cfg.nonce || ""
				}
			})
			.then(function (response) {
				return response.json().then(function (data) {
					if (!response.ok) {
						var message = data && data.message ? data.message : "خطا در دریافت محصولات.";
						throw new Error(message);
					}
					return data;
				});
			})
			.then(function (data) {
				state.page = parseInt(data.page, 10) || 1;
				state.pages = parseInt(data.pages, 10) || 1;
				state.total = parseInt(data.total, 10) || 0;
				state.perPage = parseInt(data.per_page, 10) || state.perPage;
				renderRows(data.items || []);
				renderMeta({
					items: data.items || [],
					total: state.total,
					page: state.page,
					pages: state.pages
				});
				renderPagination({
					page: state.page,
					pages: state.pages,
					has_prev: !!data.has_prev,
					has_next: !!data.has_next
				});
			})
			.catch(function (error) {
				if (tbody) {
					tbody.innerHTML = '<tr><td colspan="14" class="ept-be-empty">' + esc(error.message || "خطا در دریافت محصولات.") + "</td></tr>";
				}
				showNotice(error.message || "خطا در دریافت محصولات.", "error");
			})
			.then(function () {
				state.loading = false;
			});
	}

	function goToPage(page) {
		if (page < 1 || page > state.pages || page === state.page) {
			return;
		}
		if (!confirmDiscard()) {
			return;
		}
		state.page = page;
		fetchList();
	}

	function collectDirtyRows() {
		var rows = document.querySelectorAll("#ept-be-tbody tr[data-id]");
		var items = [];
		var hasErrors = false;

		// Clear old errors first.
		document.querySelectorAll("#ept-be-tbody .ept-be-input").forEach(function (input) {
			input.classList.remove("is-error");
		});
		document.querySelectorAll("#ept-be-tbody .ept-be-field-error").forEach(function (el) {
			el.textContent = "";
		});

		rows.forEach(function (row) {
			var id = parseInt(row.dataset.id, 10);
			if (!id) {
				return;
			}
			// Clearing a regular price clears its sale price as well.
			["site", "cash", "credit", "installment"].forEach(function (prefix) {
				var regInput = row.querySelector('.ept-be-input[data-field="' + prefix + '_regular"]');
				var saleInput = row.querySelector('.ept-be-input[data-field="' + prefix + '_sale"]');
				if (regInput && saleInput && regInput.value.trim() === "" && saleInput.value.trim() !== "") {
					saleInput.value = "";
					refreshRowDirty(row);
				}
			});

			var dirtyFields = [];
			FIELDS.forEach(function (field) {
				var input = row.querySelector('.ept-be-input[data-field="' + field + '"]');
				if (!input) {
					return;
				}
				if (input.value.trim() !== (input.getAttribute("data-original") || "")) {
					dirtyFields.push(field);
				}
			});
			if (!dirtyFields.length) {
				return;
			}

			var rowErrors = [];
			TYPE_PAIRS.forEach(function (pair) {
				var regInput = row.querySelector('.ept-be-input[data-field="' + pair.regular + '"]');
				var saleInput = row.querySelector('.ept-be-input[data-field="' + pair.sale + '"]');
				if (!regInput || !saleInput) {
					return;
				}
				var reg = parseNum(regInput.value);
				var sale = parseNum(saleInput.value);
				var labels = { site: "قیمت سایت", cash: "قیمت نقدی", credit: "قیمت اعتباری", installment: "قیمت اقساطی" };

				if (isNaN(reg)) {
					rowErrors.push({ field: pair.regular, message: labels[pair.name] + " (عادی) باید عدد مثبت باشد." });
				}
				if (isNaN(sale)) {
					rowErrors.push({ field: pair.sale, message: labels[pair.name] + " (تخفیف) باید عدد مثبت باشد." });
				}
				if (reg !== null && !isNaN(reg) && reg <= 0) {
					rowErrors.push({ field: pair.regular, message: labels[pair.name] + " (عادی) باید بزرگ‌تر از صفر باشد." });
				}
				if (sale !== null && !isNaN(sale) && sale <= 0) {
					rowErrors.push({ field: pair.sale, message: labels[pair.name] + " (تخفیف) باید بزرگ‌تر از صفر باشد." });
				}
				if (reg === null && sale !== null) {
					rowErrors.push({ field: pair.sale, message: "برای ثبت قیمت تخفیف، ابتدا قیمت عادی را وارد کنید." });
				}
				if (reg !== null && sale !== null && !isNaN(reg) && !isNaN(sale) && sale >= reg) {
					rowErrors.push({ field: pair.sale, message: "قیمت تخفیف باید کمتر از قیمت عادی باشد." });
				}
			});

			if (rowErrors.length) {
				hasErrors = true;
				rowErrors.forEach(function (err) {
					setFieldError(id, err.field, err.message);
				});
				setRowStatus(id, "خطا در مقادیر", "error");
				var first = rowErrors[0];
				setFieldError(id, first.field, first.message);
				return;
			}

			var payload = { id: id };
			dirtyFields.forEach(function (field) {
				var input = row.querySelector('.ept-be-input[data-field="' + field + '"]');
				payload[field] = input.value.trim();
			});
			items.push(payload);
		});

		refreshDirtyState();
		return { items: items, hasErrors: hasErrors };
	}

	function applySaveResults(data) {
		var updated = parseInt(data.updated, 10) || 0;
		var failed = parseInt(data.failed, 10) || 0;
		var results = data.results || [];

		results.forEach(function (result) {
			var id = parseInt(result.id, 10);
			if (!id) {
				return;
			}
			if (result.ok) {
				var prices = (result.item && result.item.prices) || {};
				FIELDS.forEach(function (field) {
					var input = inputFor(id, field);
					if (!input) {
						return;
					}
					var value = typeof prices[field] !== "undefined" ? prices[field] : "";
					input.value = value;
					input.setAttribute("data-original", value);
				});
				var row = rowById(id);
				if (row) {
					refreshRowDirty(row);
					if (result.item && result.item.updated_at) {
						var updatedCell = row.querySelector(".ept-be-updated");
						if (updatedCell) {
							updatedCell.textContent = formatUpdated(result.item.updated_at);
						}
					}
				}
				setRowStatus(id, "ذخیره شد", "success");
			} else {
				var message = result.error || "ذخیره ناموفق بود.";
				setRowStatus(id, message, "error");
				var rowEl = rowById(id);
				if (rowEl) {
					var firstDirty = rowEl.querySelector(".ept-be-input.is-dirty");
					if (firstDirty) {
						setFieldError(id, firstDirty.getAttribute("data-field"), message);
					}
				}
			}
		});

		refreshDirtyState();

		if (updated > 0 && failed === 0) {
			showNotice(faDigits(updated) + " ردیف با موفقیت ذخیره شد.", "success");
		} else if (updated > 0 && failed > 0) {
			showNotice(faDigits(updated) + " ردیف ذخیره شد و " + faDigits(failed) + " ردیف خطا داشت.", "error");
		} else if (failed > 0) {
			showNotice("هیچ ردیفی ذخیره نشد؛ پیام خطای هر ردیف را ببینید.", "error");
		}
	}

	function saveChanges() {
		if (state.saving) {
			return;
		}
		var collected = collectDirtyRows();
		if (collected.hasErrors) {
			showNotice("برخی مقادیر نامعتبر است؛ سلول‌های قرمز را اصلاح کنید.", "error");
			return;
		}
		if (!collected.items.length) {
			showNotice("تغییری برای ذخیره وجود ندارد.", "info");
			return;
		}

		state.saving = true;
		var saveBtn = document.getElementById("ept-be-save");
		var oldLabel = saveBtn ? saveBtn.textContent : "";
		if (saveBtn) {
			saveBtn.disabled = true;
			saveBtn.textContent = "در حال ذخیره…";
		}

		var url = (cfg.restBase || "").replace(/\/$/, "") + "/save";

		window
			.fetch(url, {
				method: "POST",
				credentials: "same-origin",
				headers: {
					"Content-Type": "application/json",
					"X-WP-Nonce": cfg.nonce || ""
				},
				body: JSON.stringify({ items: collected.items })
			})
			.then(function (response) {
				return response.json().then(function (data) {
					if (!response.ok) {
						var message = data && data.message ? data.message : "خطا در ذخیره تغییرات.";
						throw new Error(message);
					}
					return data;
				});
			})
			.then(function (data) {
				applySaveResults(data);
			})
			.catch(function (error) {
				showNotice(error.message || "خطا در ذخیره تغییرات.", "error");
			})
			.then(function () {
				state.saving = false;
				if (saveBtn) {
					saveBtn.textContent = oldLabel || "ذخیره تغییرات";
				}
				refreshDirtyState();
			});
	}

	function applyBulk() {
		var target = document.getElementById("ept-be-bulk-target");
		var fieldSel = document.getElementById("ept-be-bulk-field");
		var opSel = document.getElementById("ept-be-bulk-op");
		var amountInput = document.getElementById("ept-be-bulk-amount");
		if (!target || !fieldSel || !opSel || !amountInput) {
			return;
		}

		var field = fieldSel.value;
		var op = opSel.value;
		var amountRaw = amountInput.value.trim();
		var amount = parseNum(amountRaw);

		if (op === "discount" && !/_sale$/.test(field)) {
			showNotice("تخفیف درصدی فقط روی ستون‌های «تخفیف» قابل اعمال است.", "error");
			return;
		}
		if (op !== "clear") {
			if (amount === null || isNaN(amount)) {
				showNotice("مقدار یا درصد را به‌صورت عدد معتبر وارد کنید.", "error");
				return;
			}
			if (op === "set" && amount <= 0) {
				showNotice("مقدار ثابت باید بزرگ‌تر از صفر باشد.", "error");
				return;
			}
			if (op === "increase" || op === "decrease") {
				if (amount < 0) {
					showNotice("درصد باید عدد مثبت باشد.", "error");
					return;
				}
				if (op === "decrease" && amount >= 100) {
					showNotice("درصد کاهش باید کمتر از ۱۰۰ باشد.", "error");
					return;
				}
			}
			if (op === "discount" && (amount <= 0 || amount >= 100)) {
				showNotice("درصد تخفیف باید بین ۰ و ۱۰۰ باشد.", "error");
				return;
			}
		}

		var rows = Array.prototype.slice.call(document.querySelectorAll("#ept-be-tbody tr[data-id]"));
		if (target.value === "selected") {
			rows = rows.filter(function (row) {
				var check = row.querySelector(".ept-be-row-check");
				return check && check.checked;
			});
		}
		if (!rows.length) {
			showNotice("هیچ ردیفی برای اعمال انتخاب نشده است.", "error");
			return;
		}

		var changed = 0;
		var skipped = 0;

		rows.forEach(function (row) {
			var id = parseInt(row.dataset.id, 10);
			if (!id) {
				return;
			}
			var input = inputFor(id, field);
			if (!input) {
				return;
			}
			var newValue = null;

			if (op === "clear") {
				newValue = "";
				if (field === "site_regular" || field === "cash_regular" || field === "credit_regular" || field === "installment_regular") {
					var pairedSale = inputFor(id, field.replace(/_regular$/, "_sale"));
					if (pairedSale) {
						pairedSale.value = "";
						setFieldError(id, pairedSale.getAttribute("data-field"), "");
					}
				}
			} else if (op === "set") {
				newValue = numberToInput(amount);
			} else if (op === "increase" || op === "decrease") {
				var base = parseNum(input.value);
				if (base === null || isNaN(base)) {
					skipped++;
					return;
				}
				var factor = op === "increase" ? 1 + amount / 100 : 1 - amount / 100;
				var computed = base * factor;
				if (computed <= 0) {
					skipped++;
					return;
				}
				newValue = numberToInput(computed);
			} else if (op === "discount") {
				var regularField = field.replace(/_sale$/, "_regular");
				var regularInput = inputFor(id, regularField);
				var regular = regularInput ? parseNum(regularInput.value) : null;
				if (regular === null || isNaN(regular) || regular <= 0) {
					skipped++;
					return;
				}
				var saleValue = regular * (1 - amount / 100);
				if (saleValue <= 0 || saleValue >= regular) {
					skipped++;
					return;
				}
				newValue = numberToInput(saleValue);
			}

			if (newValue === null) {
				return;
			}
			input.value = newValue;
			setFieldError(id, field, "");
			setRowStatus(id, "", "");
			refreshRowDirty(row);
			changed++;
		});

		refreshDirtyState();

		if (changed > 0) {
			var message = faDigits(changed) + " سلول در جدول تغییر کرد (هنوز ذخیره نشده).";
			if (skipped > 0) {
				message += " " + faDigits(skipped) + " ردیف به دلیل خالی بودن مقدار پایه رد شد.";
			}
			showNotice(message, "success");
		} else if (skipped > 0) {
			showNotice("هیچ سلولی تغییر نکرد؛ " + faDigits(skipped) + " ردیف مقدار پایه مناسب نداشت.", "error");
		} else {
			showNotice("هیچ سلولی تغییر نکرد.", "info");
		}
	}

	function resetFilters() {
		var form = document.getElementById("ept-be-filters");
		if (!form) {
			return;
		}
		form.reset();
		if ($ && $.fn && $.fn.selectWoo) {
			$("#ept-be-filters select.ept-be-select")
				.val(null)
				.trigger("change");
		}
		state.page = 1;
		fetchList();
	}

	function initSelects() {
		if (!$ || !$.fn || !$.fn.selectWoo) {
			return;
		}
		$("#ept-be-filters select.ept-be-select").each(function () {
			var $select = $(this);
			$select.selectWoo({
				width: "100%",
				placeholder: $select.data("placeholder") || "انتخاب کنید",
				allowClear: true,
				closeOnSelect: false
			});
		});
	}

	function init() {
		if (!document.getElementById("ept-be-app")) {
			return;
		}
		initSelects();

		var filters = document.getElementById("ept-be-filters");
		if (filters) {
			filters.addEventListener("submit", function (event) {
				event.preventDefault();
				if (!confirmDiscard()) {
					return;
				}
				state.page = 1;
				fetchList();
			});
		}

		var resetBtn = document.getElementById("ept-be-filter-reset");
		if (resetBtn) {
			resetBtn.addEventListener("click", function () {
				if (!confirmDiscard()) {
					return;
				}
				resetFilters();
			});
		}

		var tbody = document.getElementById("ept-be-tbody");
		if (tbody) {
			tbody.addEventListener("input", function (event) {
				var target = event.target;
				if (!target || !target.classList.contains("ept-be-input")) {
					return;
				}
				var id = target.getAttribute("data-id");
				var field = target.getAttribute("data-field");
				setFieldError(id, field, "");
				setRowStatus(id, "", "");
				var row = target.closest("tr");
				if (row && (field === "site_regular" || field === "cash_regular" || field === "credit_regular" || field === "installment_regular") && target.value.trim() === "") {
					var pairedSale = row.querySelector('.ept-be-input[data-field="' + field.replace(/_regular$/, "_sale") + '"]');
					if (pairedSale && pairedSale.value.trim() !== "") {
						pairedSale.value = "";
						setFieldError(id, pairedSale.getAttribute("data-field"), "");
					}
				}
				if (row) {
					refreshRowDirty(row);
				}
				refreshDirtyState();
			});
			tbody.addEventListener("change", function (event) {
				var target = event.target;
				if (target && target.classList.contains("ept-be-row-check")) {
					var all = tbody.querySelectorAll(".ept-be-row-check");
					var checked = tbody.querySelectorAll(".ept-be-row-check:checked");
					var checkAll = document.getElementById("ept-be-check-all");
					if (checkAll) {
						checkAll.checked = all.length > 0 && checked.length === all.length;
					}
				}
			});
		}

		var checkAll = document.getElementById("ept-be-check-all");
		if (checkAll) {
			checkAll.addEventListener("change", function () {
				var checked = checkAll.checked;
				document.querySelectorAll("#ept-be-tbody .ept-be-row-check").forEach(function (box) {
					box.checked = checked;
				});
			});
		}

		var saveBtn = document.getElementById("ept-be-save");
		if (saveBtn) {
			saveBtn.addEventListener("click", saveChanges);
		}

		var bulkApply = document.getElementById("ept-be-bulk-apply");
		if (bulkApply) {
			bulkApply.addEventListener("click", applyBulk);
		}

		var opSel = document.getElementById("ept-be-bulk-op");
		var amountWrap = document.getElementById("ept-be-bulk-amount-wrap");
		if (opSel && amountWrap) {
			opSel.addEventListener("change", function () {
				amountWrap.style.display = opSel.value === "clear" ? "none" : "";
			});
		}

		var metaEl = document.getElementById("ept-be-meta");
		if (metaEl) {
			metaEl.addEventListener("change", function (event) {
				var target = event.target;
				if (!target || target.id !== "ept-be-perpage") {
					return;
				}
				if (!confirmDiscard()) {
					target.value = String(state.perPage);
					return;
				}
				state.perPage = parseInt(target.value, 10) || 50;
				state.page = 1;
				fetchList();
			});
		}

		var pagination = document.getElementById("ept-be-pagination");
		if (pagination) {
			pagination.addEventListener("click", function (event) {
				var btn = event.target.closest("button[data-page]");
				if (!btn || btn.disabled) {
					return;
				}
				var dir = btn.getAttribute("data-page");
				goToPage(dir === "next" ? state.page + 1 : state.page - 1);
			});
		}

		window.addEventListener("beforeunload", function (event) {
			if (hasUnsaved()) {
				event.preventDefault();
				event.returnValue = "";
			}
		});

		fetchList();
	}

	if (document.readyState === "loading") {
		document.addEventListener("DOMContentLoaded", init);
	} else {
		init();
	}
})(window.jQuery);
