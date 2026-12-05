(function ($) {
	'use strict';

	var $tbody = $('#ma-fields-sortable');

	if (!$tbody.length) {
		return;
	}

	function refreshPriorities() {
		$tbody.children('tr').each(function (index) {
			$(this)
				.find('.ma-priority')
				.val((index + 1) * 10);
		});
	}

	function escapeAttr(str) {
		return String(str)
			.replace(/&/g, '&amp;')
			.replace(/"/g, '&quot;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;');
	}

	function normalizeKey(raw) {
		var key = String(raw || '')
			.trim()
			.toLowerCase()
			.replace(/[^a-z0-9_]/g, '_')
			.replace(/^_+|_+$/g, '');
		if (!key) {
			return '';
		}
		if (key.indexOf('billing_') !== 0) {
			key = 'billing_' + key;
		}
		if (!/^billing_[a-z][a-z0-9_]*$/.test(key)) {
			return '';
		}
		return key;
	}

	function keyExists(key) {
		return $tbody.children('tr[data-key="' + key + '"]').length > 0;
	}

	function buildCustomRow(key, label) {
		var name = 'ma_fields[' + key + ']';
		return (
			'<tr class="ma-row--custom" data-key="' +
			escapeAttr(key) +
			'">' +
			'<td class="ma-col-handle">' +
			'<span class="ma-drag-handle" title="بکشید">⋮⋮</span>' +
			'<input type="hidden" class="ma-priority" name="' +
			name +
			'[priority]" value="200" />' +
			'<input type="hidden" name="' +
			name +
			'[custom]" value="1" />' +
			'</td>' +
			'<td><code>' +
			escapeAttr(key) +
			'</code><div class="ma-muted">text</div>' +
			'<span class="ma-badge ma-badge--custom">سفارشی</span></td>' +
			'<td>' +
			'<input type="text" class="regular-text" name="' +
			name +
			'[label]" value="' +
			escapeAttr(label) +
			'" />' +
			'<input type="text" class="regular-text ma-placeholder" name="' +
			name +
			'[placeholder]" value="" placeholder="نگهدارنده" />' +
			'</td>' +
			'<td><select name="' +
			name +
			'[width]">' +
			'<option value="full" selected>ستون کامل</option>' +
			'<option value="half">نیم‌ستون (دوتایی)</option>' +
			'</select></td>' +
			'<td><input type="text" class="regular-text" name="' +
			name +
			'[class]" value="" placeholder="my-class" dir="ltr" /></td>' +
			'<td><input type="checkbox" name="' +
			name +
			'[hidden]" value="1" /></td>' +
			'<td><input type="checkbox" name="' +
			name +
			'[required]" value="1" /></td>' +
			'<td><input type="checkbox" name="' +
			name +
			'[enabled]" value="1" checked /></td>' +
			'<td class="ma-col-actions">' +
			'<button type="button" class="button-link-delete ma-remove-field">حذف</button>' +
			'</td>' +
			'</tr>'
		);
	}

	if ($.fn.sortable) {
		$tbody.sortable({
			handle: '.ma-drag-handle',
			axis: 'y',
			helper: function (e, tr) {
				var $originals = tr.children();
				var $helper = tr.clone();
				$helper.children().each(function (index) {
					$(this).width($originals.eq(index).width());
				});
				return $helper;
			},
			update: refreshPriorities,
		});
	}

	$('#ma-add-custom-field').on('click', function () {
		var slug = window.prompt(
			'شناسه فیلد (انگلیسی، بدون فاصله)\nمثال: national_code',
			'national_code'
		);
		if (slug === null) {
			return;
		}
		var key = normalizeKey(slug);
		if (!key) {
			window.alert('شناسه نامعتبر است. فقط حروف انگلیسی، عدد و _ مجاز است.');
			return;
		}
		if (keyExists(key)) {
			window.alert('این فیلد از قبل وجود دارد.');
			return;
		}
		var label = window.prompt('برچسب فارسی فیلد', 'کد ملی');
		if (label === null) {
			return;
		}
		label = String(label).trim() || key;
		$tbody.append(buildCustomRow(key, label));
		refreshPriorities();
	});

	$tbody.on('click', '.ma-remove-field', function () {
		if (!window.confirm('این فیلد سفارشی حذف شود؟')) {
			return;
		}
		$(this).closest('tr').remove();
		refreshPriorities();
	});

	$('#ma-fields-form').on('submit', refreshPriorities);
})(jQuery);
