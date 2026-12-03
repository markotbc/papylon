<?php
/**
 * Woodmart child theme.
 */

/**
 * Parent + child style.css (kept from the original child theme).
 */
function woodmart_child_enqueue_styles() {
	wp_register_style( 'child-style', get_stylesheet_directory_uri() . '/style.css', array( 'woodmart-style' ), woodmart_get_theme_info( 'Version' ) );
	wp_style_add_data( 'child-style', 'path', get_stylesheet_directory() . '/style.css' );

	wp_enqueue_style( 'child-style' );
}
add_action( 'wp_enqueue_scripts', 'woodmart_child_enqueue_styles', 10010 );

/**
 * Compiled assets (assets/dest, built by Gulp).
 */
function papylon_scripts_styles() {
	$dir = get_stylesheet_directory();

	if ( file_exists( $dir . '/assets/dest/css/main.css' ) ) {
		wp_enqueue_style( 'main', papylon_asset( 'assets/dest/css/main.css' ), array( 'child-style' ), filemtime( $dir . '/assets/dest/css/main.css' ) );
	}

	foreach ( array( 'main', 'shop' ) as $handle ) {
		$file = "assets/dest/js/{$handle}.js";
		if ( file_exists( "$dir/$file" ) ) {
			wp_enqueue_script( $handle, papylon_asset( $file ), array(), filemtime( "$dir/$file" ), true );
		}
	}
}
add_action( 'wp_enqueue_scripts', 'papylon_scripts_styles', 10020 );

/**
 * Cache-busting outside production.
 */
function papylon_asset( $path ) {
	if ( wp_get_environment_type() === 'production' ) {
		return get_stylesheet_directory_uri() . '/' . $path;
	}

	return add_query_arg( 'time', time(), get_stylesheet_directory_uri() . '/' . $path );
}

/* Load custom includes (shortcodes, helpers): every inc/*.php is auto-loaded */
foreach ( glob( get_stylesheet_directory() . '/inc/*.php' ) as $papylon_inc ) {
	require_once $papylon_inc;
}

add_filter( 'woocommerce_checkout_fields', 'remove_shiprate_other_city_field', 9999 );
function remove_shiprate_other_city_field( $fields ) {
    unset( $fields['billing']['billing_city_text'] );
    unset( $fields['shipping']['shipping_city_text'] );
    return $fields;
}

/**
 * Google Tag Manager (container GTM-P7XXRSB).
 * Output only on production so local/staging traffic doesn't reach live analytics.
 */
define( 'PAPYLON_GTM_ID', 'GTM-P7XXRSB' );

function papylon_gtm_enabled() {
    return wp_get_environment_type() === 'production';
}

add_action( 'wp_head', 'papylon_gtm_head', 1 );
function papylon_gtm_head() {
    if ( ! papylon_gtm_enabled() ) {
        return;
    }
    ?>
    <!-- Google Tag Manager -->
    <script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':
    new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],
    j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=
    'https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);
    })(window,document,'script','dataLayer','<?php echo esc_js( PAPYLON_GTM_ID ); ?>');</script>
    <!-- End Google Tag Manager -->
    <?php
}

add_action( 'wp_body_open', 'papylon_gtm_body', 1 );
function papylon_gtm_body() {
    if ( ! papylon_gtm_enabled() ) {
        return;
    }
    ?>
    <!-- Google Tag Manager (noscript) -->
    <noscript><iframe src="https://www.googletagmanager.com/ns.html?id=<?php echo esc_attr( PAPYLON_GTM_ID ); ?>"
    height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
    <!-- End Google Tag Manager (noscript) -->
    <?php
}
