<?php
/**
 * Admin field editor.
 *
 * @package MultiAddresses
 *
 * @var array    $fields
 * @var string[] $locked
 * @var array    $settings
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

settings_errors( 'ma_fields' );
?>
<div class="wrap ma-admin" dir="rtl">
	<h1><?php esc_html_e( 'مدیریت فیلدهای آدرس', 'multi-addresses' ); ?></h1>
	<p class="description">
		<?php esc_html_e( 'ردیف‌ها را بکشید تا ترتیب عوض شود. عرض «نیم‌ستون» برای چیدمان دوتایی است. برای فیلدهایی مثل کد ملی از «افزودن فیلد سفارشی» استفاده کنید.', 'multi-addresses' ); ?>
	</p>

	<form method="post" id="ma-fields-form">
		<?php wp_nonce_field( 'ma_save_fields', 'ma_fields_nonce' ); ?>

		<table class="form-table ma-admin__general" role="presentation">
			<tr>
				<th scope="row">
					<label for="ma_accent_color"><?php esc_html_e( 'رنگ اصلی', 'multi-addresses' ); ?></label>
				</th>
				<td>
					<input
						type="color"
						id="ma_accent_color"
						value="<?php echo esc_attr( $settings['accent_color'] ?? '#2563eb' ); ?>"
					/>
					<input
						type="text"
						id="ma_accent_color_text"
						class="regular-text"
						name="ma_settings[accent_color]"
						value="<?php echo esc_attr( $settings['accent_color'] ?? '#2563eb' ); ?>"
						dir="ltr"
						pattern="^#([A-Fa-f0-9]{6})$"
					/>
					<p class="description"><?php esc_html_e( 'رنگ حاشیه کارت انتخاب‌شده، دکمه ذخیره و حالت فعال.', 'multi-addresses' ); ?></p>
				</td>
			</tr>
		</table>

		<div class="ma-admin__toolbar">
			<button type="submit" class="button button-primary"><?php esc_html_e( 'ذخیره تغییرات', 'multi-addresses' ); ?></button>
			<button type="button" class="button" id="ma-add-custom-field"><?php esc_html_e( 'افزودن فیلد سفارشی', 'multi-addresses' ); ?></button>
			<button type="submit" name="ma_reset_fields" value="1" class="button" onclick="return confirm('<?php echo esc_js( __( 'بازگردانی تنظیمات به پیش‌فرض؟ فیلدهای سفارشی حذف می‌شوند.', 'multi-addresses' ) ); ?>');">
				<?php esc_html_e( 'بازگرداندن فیلدهای پیش‌فرض', 'multi-addresses' ); ?>
			</button>
		</div>

		<table class="widefat striped ma-admin__table">
			<thead>
				<tr>
					<th class="ma-col-handle"><?php esc_html_e( 'ترتیب', 'multi-addresses' ); ?></th>
					<th><?php esc_html_e( 'نام', 'multi-addresses' ); ?></th>
					<th><?php esc_html_e( 'برچسب', 'multi-addresses' ); ?></th>
					<th><?php esc_html_e( 'عرض', 'multi-addresses' ); ?></th>
					<th><?php esc_html_e( 'کلاس CSS', 'multi-addresses' ); ?></th>
					<th><?php esc_html_e( 'مخفی', 'multi-addresses' ); ?></th>
					<th><?php esc_html_e( 'ضروری', 'multi-addresses' ); ?></th>
					<th><?php esc_html_e( 'فعال', 'multi-addresses' ); ?></th>
					<th class="ma-col-actions"><?php esc_html_e( 'عملیات', 'multi-addresses' ); ?></th>
				</tr>
			</thead>
			<tbody id="ma-fields-sortable">
				<?php foreach ( $fields as $key => $field ) : ?>
					<?php
					$is_locked = in_array( $key, $locked, true );
					$is_custom = ! empty( $field['custom'] );
					$width     = isset( $field['width'] ) && 'half' === $field['width'] ? 'half' : 'full';
					$row_cls   = $is_locked ? 'ma-row--locked' : ( $is_custom ? 'ma-row--custom' : '' );
					?>
					<tr class="<?php echo esc_attr( $row_cls ); ?>" data-key="<?php echo esc_attr( $key ); ?>">
						<td class="ma-col-handle">
							<span class="ma-drag-handle" title="<?php esc_attr_e( 'بکشید', 'multi-addresses' ); ?>">⋮⋮</span>
							<input type="hidden" class="ma-priority" name="ma_fields[<?php echo esc_attr( $key ); ?>][priority]" value="<?php echo esc_attr( (int) $field['priority'] ); ?>" />
							<?php if ( $is_custom ) : ?>
								<input type="hidden" name="ma_fields[<?php echo esc_attr( $key ); ?>][custom]" value="1" />
							<?php endif; ?>
						</td>
						<td>
							<code><?php echo esc_html( $key ); ?></code>
							<div class="ma-muted"><?php echo esc_html( $field['type'] ); ?></div>
							<?php if ( $is_locked ) : ?>
								<span class="ma-badge"><?php esc_html_e( 'ضروری سیستم', 'multi-addresses' ); ?></span>
							<?php elseif ( $is_custom ) : ?>
								<span class="ma-badge ma-badge--custom"><?php esc_html_e( 'سفارشی', 'multi-addresses' ); ?></span>
							<?php endif; ?>
						</td>
						<td>
							<input type="text" class="regular-text" name="ma_fields[<?php echo esc_attr( $key ); ?>][label]" value="<?php echo esc_attr( $field['label'] ); ?>" />
							<input type="text" class="regular-text ma-placeholder" name="ma_fields[<?php echo esc_attr( $key ); ?>][placeholder]" value="<?php echo esc_attr( $field['placeholder'] ?? '' ); ?>" placeholder="<?php esc_attr_e( 'نگهدارنده', 'multi-addresses' ); ?>" />
						</td>
						<td>
							<select name="ma_fields[<?php echo esc_attr( $key ); ?>][width]">
								<option value="full" <?php selected( $width, 'full' ); ?>><?php esc_html_e( 'ستون کامل', 'multi-addresses' ); ?></option>
								<option value="half" <?php selected( $width, 'half' ); ?>><?php esc_html_e( 'نیم‌ستون (دوتایی)', 'multi-addresses' ); ?></option>
							</select>
						</td>
						<td>
							<input type="text" class="regular-text" name="ma_fields[<?php echo esc_attr( $key ); ?>][class]" value="<?php echo esc_attr( $field['class'] ?? '' ); ?>" placeholder="my-class" dir="ltr" />
						</td>
						<td>
							<input type="checkbox" name="ma_fields[<?php echo esc_attr( $key ); ?>][hidden]" value="1" <?php checked( ! empty( $field['hidden'] ) ); ?> />
						</td>
						<td>
							<input type="checkbox" name="ma_fields[<?php echo esc_attr( $key ); ?>][required]" value="1" <?php checked( ! empty( $field['required'] ) ); ?> <?php disabled( $is_locked ); ?> />
							<?php if ( $is_locked ) : ?>
								<input type="hidden" name="ma_fields[<?php echo esc_attr( $key ); ?>][required]" value="1" />
							<?php endif; ?>
						</td>
						<td>
							<input type="checkbox" name="ma_fields[<?php echo esc_attr( $key ); ?>][enabled]" value="1" <?php checked( ! empty( $field['enabled'] ) ); ?> <?php disabled( $is_locked ); ?> />
							<?php if ( $is_locked ) : ?>
								<input type="hidden" name="ma_fields[<?php echo esc_attr( $key ); ?>][enabled]" value="1" />
							<?php endif; ?>
						</td>
						<td class="ma-col-actions">
							<?php if ( $is_custom ) : ?>
								<button type="button" class="button-link-delete ma-remove-field"><?php esc_html_e( 'حذف', 'multi-addresses' ); ?></button>
							<?php else : ?>
								<span class="ma-muted">—</span>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<p class="submit">
			<button type="submit" class="button button-primary"><?php esc_html_e( 'ذخیره تغییرات', 'multi-addresses' ); ?></button>
		</p>
	</form>
</div>
