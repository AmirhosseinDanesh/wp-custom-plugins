<?php
/**
 * Standalone QR landing route: /pt/{product-slug}/
 *
 * Renders only the price table, without loading the product page or theme
 * header/footer. On mobile the table fills the viewport and cannot be closed.
 *
 * @package EyvanPriceTable
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EPT_Landing {

	const QUERY_VAR = 'ept_product_slug';
	const ROUTE     = 'pt';
	const OPTION    = 'ept_rewrite_version';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'add_rewrite_rules' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'init', array( __CLASS__, 'maybe_flush_rules' ), 99 );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 0 );
	}

	/**
	 * Register the /pt/{slug}/ rewrite rule.
	 */
	public static function add_rewrite_rules() {
		add_rewrite_rule(
			'^' . self::ROUTE . '/([^/]+)/?$',
			'index.php?' . self::QUERY_VAR . '=$matches[1]',
			'top'
		);
	}

	/**
	 * Public query var.
	 *
	 * @param array $vars Query vars.
	 * @return array
	 */
	public static function query_vars( $vars ) {
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	/**
	 * Flush rewrite rules once per plugin version.
	 */
	public static function maybe_flush_rules() {
		$stored = (string) get_option( self::OPTION, '' );
		if ( EPT_VERSION === $stored ) {
			return;
		}
		self::add_rewrite_rules();
		flush_rewrite_rules( false );
		update_option( self::OPTION, EPT_VERSION );
	}

	/**
	 * Render the standalone page when the route matches.
	 */
	public static function maybe_render() {
		$slug = get_query_var( self::QUERY_VAR );
		if ( ! is_string( $slug ) || '' === $slug ) {
			return;
		}

		$product_id = self::find_product_id( (string) $slug );
		if ( ! $product_id ) {
			self::send_404();
			return;
		}

		$product = wc_get_product( $product_id );
		if ( ! $product || 'publish' !== $product->get_status() ) {
			self::send_404();
			return;
		}

		self::render_page( $product );
		exit;
	}

	/**
	 * Find a published product ID by slug, including Persian/encoded slugs.
	 *
	 * @param string $slug Raw slug from the URL.
	 * @return int
	 */
	private static function find_product_id( $slug ) {
		$slug = trim( (string) $slug );
		if ( '' === $slug ) {
			return 0;
		}

		$decoded   = rawurldecode( $slug );
		$candidates = array( $slug, $decoded, sanitize_title( $decoded ) );
		if ( function_exists( 'utf8_uri_encode' ) ) {
			$candidates[] = utf8_uri_encode( $decoded, 200 );
		}
		$candidates = array_values( array_unique( array_filter( $candidates ) ) );

		foreach ( $candidates as $candidate ) {
			$post = get_page_by_path( $candidate, OBJECT, 'product' );
			if ( $post && 'product' === $post->post_type && 'publish' === $post->post_status ) {
				return (int) $post->ID;
			}
		}

		foreach ( $candidates as $candidate ) {
			$ids = get_posts(
				array(
					'name'          => $candidate,
					'post_type'     => 'product',
					'post_status'   => 'publish',
					'numberposts'   => 1,
					'fields'        => 'ids',
					'no_found_rows' => true,
				)
			);
			if ( ! empty( $ids ) ) {
				return (int) $ids[0];
			}
		}

		global $wpdb;
		foreach ( $candidates as $candidate ) {
			$id = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish' AND post_name = %s LIMIT 1",
					$candidate
				)
			);
			if ( $id ) {
				return (int) $id;
			}
		}

		return 0;
	}

	/**
	 * Mark the current request as a 404.
	 */
	private static function send_404() {
		global $wp_query;
		if ( $wp_query ) {
			$wp_query->set_404();
		}
		status_header( 404 );
		nocache_headers();
	}

	/**
	 * Output the minimal standalone document.
	 *
	 * @param WC_Product $product Product.
	 */
	private static function render_page( $product ) {
		$product_id = $product->get_id();
		$settings   = EPT_Settings::all();
		$config     = EPT_Frontend::config( $product_id, true );
		$title      = get_the_title( $product_id );
		$site_name  = get_bloginfo( 'name' );
		$css_url    = EPT_URL . 'assets/css/frontend.css?ver=' . rawurlencode( EPT_VERSION );
		$js_url     = EPT_URL . 'assets/js/frontend.js?ver=' . rawurlencode( EPT_VERSION );
		$uploads    = wp_get_upload_dir();
		$font_base  = trailingslashit( $uploads['baseurl'] ) . '2026/10/';

		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		?>
<!doctype html>
<html lang="fa-IR" dir="rtl">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
	<title><?php echo esc_html( $title . ' - ' . $site_name ); ?></title>
	<style>
		@font-face{font-family:'Iransans';font-style:normal;font-weight:400;font-display:swap;src:url('<?php echo esc_url( $font_base . 'IRANSansXFaNum-Regular.woff2' ); ?>') format('woff2'),url('<?php echo esc_url( $font_base . 'IRANSansXFaNum-Regular.woff' ); ?>') format('woff');}
		@font-face{font-family:'Iransans';font-style:normal;font-weight:500;font-display:swap;src:url('<?php echo esc_url( $font_base . 'IRANSansXFaNum-DemiBold.woff2' ); ?>') format('woff2'),url('<?php echo esc_url( $font_base . 'IRANSansXFaNum-DemiBold.woff' ); ?>') format('woff');}
		@font-face{font-family:'Iransans';font-style:normal;font-weight:700;font-display:swap;src:url('<?php echo esc_url( $font_base . 'IRANSansXFaNum-ExtraBold.woff2' ); ?>') format('woff2'),url('<?php echo esc_url( $font_base . 'IRANSansXFaNum-ExtraBold.woff' ); ?>') format('woff');}
	</style>
	<link rel="stylesheet" href="<?php echo esc_url( $css_url ); ?>">
</head>
<body class="ept-standalone-page">
	<?php EPT_Frontend::render_shell( $settings, true ); ?>
	<script>window.eptTable = <?php echo wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?>;</script>
	<script src="<?php echo esc_url( $js_url ); ?>" defer></script>
</body>
</html>
		<?php
	}
}
