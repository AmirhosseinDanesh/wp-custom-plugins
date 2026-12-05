<?php
/**
 * Checkout address cards.
 *
 * @package MultiAddresses
 *
 * @var array  $addresses
 * @var string $default_id
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$repo = \MultiAddresses\Addresses::instance();
?>
<div class="ma-addresses ma-addresses--checkout" id="ma-checkout-addresses" dir="rtl">
	<input type="hidden" name="ma_selected_address" id="ma_selected_address" value="<?php echo esc_attr( $default_id ); ?>" />

	<div class="ma-addresses__grid">
		<?php foreach ( $addresses as $row ) : ?>
			<?php
			$parts    = $repo->display_parts( $row );
			$is_def   = (string) $row['id'] === (string) $default_id;
			$card_cls = 'ma-card ma-card--address' . ( $is_def ? ' is-selected' : '' );
			?>
			<div class="<?php echo esc_attr( $card_cls ); ?>" data-ma-id="<?php echo esc_attr( $row['id'] ); ?>">
				<div class="ma-card__head">
					<div class="ma-card__title"><?php echo esc_html( $parts['label'] ? $parts['label'] : __( 'آدرس', 'multi-addresses' ) ); ?></div>
					<label class="ma-card__radio">
						<input type="radio" name="ma_address_radio" value="<?php echo esc_attr( $row['id'] ); ?>" <?php checked( $is_def ); ?> />
						<span class="ma-card__radio-text"><?php echo $is_def ? esc_html__( 'به این آدرس ارسال خواهد شد', 'multi-addresses' ) : esc_html__( 'به این آدرس بفرستید', 'multi-addresses' ); ?></span>
					</label>
				</div>

				<div class="ma-card__body">
					<?php if ( $parts['name'] ) : ?>
						<div class="ma-card__line ma-card__line--name"><?php echo esc_html( $parts['name'] ); ?></div>
					<?php endif; ?>
					<?php if ( $parts['address'] ) : ?>
						<div class="ma-card__line ma-card__line--address"><?php echo esc_html( $parts['address'] ); ?></div>
					<?php endif; ?>
					<?php if ( $parts['postcode'] ) : ?>
						<div class="ma-card__line ma-card__line--postcode"><?php echo esc_html( $parts['postcode'] ); ?></div>
					<?php endif; ?>
					<?php if ( $parts['phone'] ) : ?>
						<div class="ma-card__line ma-card__line--phone"><?php echo esc_html( $parts['phone'] ); ?></div>
					<?php endif; ?>
				</div>

				<div class="ma-card__actions">
					<button type="button" class="ma-card__btn ma-card__btn--edit" data-ma-edit="<?php echo esc_attr( $row['id'] ); ?>"><?php esc_html_e( 'ویرایش', 'multi-addresses' ); ?></button>
					<button type="button" class="ma-card__btn ma-card__btn--delete" data-ma-delete="<?php echo esc_attr( $row['id'] ); ?>"><?php esc_html_e( 'حذف', 'multi-addresses' ); ?></button>
				</div>
			</div>
		<?php endforeach; ?>

		<button type="button" class="ma-card ma-card--add" id="ma-add-address" aria-label="<?php esc_attr_e( 'افزودن آدرس جدید', 'multi-addresses' ); ?>">
			<span class="ma-card__plus" aria-hidden="true">+</span>
			<span class="ma-card__add-label"><?php esc_html_e( 'اضافه کردن نشانی جدید', 'multi-addresses' ); ?></span>
		</button>
	</div>

	<div class="ma-modal" id="ma-address-modal" hidden dir="rtl">
		<div class="ma-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="ma-modal-title">
			<div class="ma-modal__head">
				<h3 id="ma-modal-title"><?php esc_html_e( 'افزودن آدرس جدید', 'multi-addresses' ); ?></h3>
				<button type="button" class="ma-modal__close" id="ma-modal-close" aria-label="<?php esc_attr_e( 'بستن', 'multi-addresses' ); ?>">&times;</button>
			</div>
			<div class="ma-modal__body" id="ma-modal-fields"></div>
			<div class="ma-modal__foot">
				<button type="button" class="ma-btn ma-btn--primary" id="ma-modal-save"><?php esc_html_e( 'ذخیره آدرس', 'multi-addresses' ); ?></button>
				<button type="button" class="ma-btn ma-btn--ghost" id="ma-modal-cancel"><?php esc_html_e( 'انصراف', 'multi-addresses' ); ?></button>
			</div>
		</div>
	</div>
</div>
