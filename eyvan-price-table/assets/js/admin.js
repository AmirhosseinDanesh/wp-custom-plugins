(function ($) {
	"use strict";

	function preview() {
		var box = document.getElementById("ept-formula-preview");
		if (!box) {
			return;
		}
		var sample = Number(box.getAttribute("data-sample") || 1000000);
		var credit = readPercent("credit");
		var installment = readPercent("installment");
		var round = document.querySelector('select[name="ept_settings[round_to]"]');
		var step = round ? Number(round.value || 1) : 1;
		setPreview("credit", credit, sample, step);
		setPreview("installment", installment, sample, step);
	}

	function readPercent(kind) {
		var input = document.querySelector('[data-ept-percent="' + kind + '"]');
		if (!input || input.value.trim() === "") {
			return null;
		}
		var raw = input.value.replace(/[٪%,،]/g, "").replace(/[۰-۹]/g, function (d) {
			return "۰۱۲۳۴۵۶۷۸۹".indexOf(d);
		});
		var number = Number(raw);
		return isNaN(number) ? null : number;
	}

	function setPreview(kind, percent, sample, step) {
		var el = document.querySelector('[data-preview="' + kind + '"]');
		if (!el) {
			return;
		}
		var label = kind === "credit" ? "قیمت اعتباری" : "قیمت اقساطی";
		if (percent === null) {
			el.textContent = label + ": —";
			return;
		}
		var value = sample * (1 + percent / 100);
		if (step > 1) {
			value = Math.round(value / step) * step;
		} else {
			value = Math.round(value);
		}
		el.textContent = label + ": " + value.toLocaleString("fa-IR") + " تومان";
	}

	document.addEventListener("input", function (event) {
		if (event.target.closest(".ept-settings-form")) {
			preview();
		}
	});
	document.addEventListener("change", function (event) {
		if (event.target.closest(".ept-settings-form")) {
			preview();
		}
	});
	preview();

	if (!$ ) {
		return;
	}

	function initProductPicker() {
		var $select = $("#ept_add_product");
		if (!$select.length || !$.fn.selectWoo || typeof wc_enhanced_select_params === "undefined") {
			return;
		}

		if ($select.hasClass("select2-hidden-accessible")) {
			$select.selectWoo("destroy");
		}

		$select.selectWoo({
			width: "100%",
			placeholder: $select.data("placeholder") || "جستجو و انتخاب محصول",
			allowClear: false,
			closeOnSelect: false,
			minimumInputLength: 2,
			escapeMarkup: function (markup) {
				return markup;
			},
			ajax: {
				url: wc_enhanced_select_params.ajax_url,
				dataType: "json",
				delay: 250,
				data: function (params) {
					return {
						term: params.term,
						action: "woocommerce_json_search_products",
						security: wc_enhanced_select_params.search_products_nonce
					};
				},
				processResults: function (data) {
					var terms = [];
					if (data) {
						$.each(data, function (id, text) {
							terms.push({ id: id, text: text });
						});
					}
					return { results: terms };
				},
				cache: true
			}
		});

		$select.on("select2:select", function () {
			window.setTimeout(function () {
				$select.selectWoo("open");
			}, 0);
			makeChoicesSortable($select);
		});

		$select.on("select2:unselect", function () {
			makeChoicesSortable($select);
		});

		makeChoicesSortable($select);
	}

	function makeChoicesSortable($select) {
		var $rendered = $select.next(".select2-container").find("ul.select2-selection__rendered");
		if (!$rendered.length || !$.fn.sortable) {
			return;
		}
		if ($rendered.hasClass("ui-sortable")) {
			$rendered.sortable("destroy");
		}
		$rendered.sortable({
			items: "> li.select2-selection__choice",
			tolerance: "pointer",
			update: function () {
				$rendered.find("li.select2-selection__choice").each(function () {
					var data = $(this).data("data");
					if (!data || !data.id) {
						return;
					}
					var $option = $select.children('option[value="' + data.id + '"]');
					if ($option.length) {
						$select.append($option);
					}
				});
			}
		});
	}

	function buildQr() {
		var input = document.querySelector(".ept-qr-url");
		if (!input || !input.value || typeof qrcode !== "function") {
			return null;
		}
		var qr = qrcode(0, "M");
		qr.addData(input.value);
		qr.make();
		return qr;
	}

	function renderQr() {
		var box = document.getElementById("ept-qr-preview");
		var qr = buildQr();
		if (!box || !qr) {
			return;
		}
		var img = document.createElement("img");
		img.src = qr.createDataURL(8, 32);
		img.alt = "QR کد جدول قیمت";
		img.width = 240;
		img.height = 240;
		box.innerHTML = "";
		box.appendChild(img);
	}

	function downloadQr() {
		var qr = buildQr();
		var box = document.querySelector(".ept-qr-box");
		if (!qr || !box) {
			return;
		}
		var image = new Image();
		image.onload = function () {
			var canvas = document.createElement("canvas");
			canvas.width = image.width;
			canvas.height = image.height;
			var ctx = canvas.getContext("2d");
			ctx.fillStyle = "#ffffff";
			ctx.fillRect(0, 0, canvas.width, canvas.height);
			ctx.drawImage(image, 0, 0);
			var link = document.createElement("a");
			var id = box.getAttribute("data-product-id") || "product";
			link.download = "qr-price-table-" + id + ".png";
			link.href = canvas.toDataURL("image/png");
			document.body.appendChild(link);
			link.click();
			link.remove();
		};
		image.src = qr.createDataURL(10, 40);
	}

	function printQr() {
		var qr = buildQr();
		var box = document.querySelector(".ept-qr-box");
		var input = document.querySelector(".ept-qr-url");
		if (!qr || !box || !input) {
			return;
		}
		var title = box.getAttribute("data-product-title") || "جدول قیمت";
		var frame = document.getElementById("ept-qr-print-frame");
		if (!frame) {
			frame = document.createElement("iframe");
			frame.id = "ept-qr-print-frame";
			frame.setAttribute("aria-hidden", "true");
			frame.style.cssText = "position:fixed;width:0;height:0;border:0;right:0;bottom:0;";
			document.body.appendChild(frame);
		}
		var doc = frame.contentDocument;
		doc.open();
		doc.write(
			"<!DOCTYPE html><html lang=\"fa\" dir=\"rtl\"><head><meta charset=\"utf-8\"><title>چاپ QR</title>" +
			"<style>body{font-family:Tahoma,sans-serif;text-align:center;padding:32px;color:#222}img{width:320px;height:320px}p{direction:ltr;word-break:break-all;font-size:12px}</style>" +
			"</head><body>" +
			"<h1></h1><img alt=\"QR\"><p></p>" +
			"</body></html>"
		);
		doc.close();
		doc.querySelector("h1").textContent = title;
		doc.querySelector("p").textContent = input.value;
		var img = doc.querySelector("img");
		img.onload = function () {
			frame.contentWindow.focus();
			frame.contentWindow.print();
		};
		img.src = qr.createDataURL(10, 40);
	}

	$(function () {
		initProductPicker();
		renderQr();

		$(document).on("click", ".ept-download-qr", downloadQr);
		$(document).on("click", ".ept-print-qr", printQr);

		$(document).on("click", ".ept-copy-qr", function () {
			var input = document.querySelector(".ept-qr-url");
			if (!input) {
				return;
			}
			input.select();
			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(input.value);
			} else {
				document.execCommand("copy");
			}
			this.textContent = "کپی شد";
			var btn = this;
			setTimeout(function () {
				btn.textContent = "کپی لینک";
			}, 1500);
		});
	});
})(window.jQuery);
