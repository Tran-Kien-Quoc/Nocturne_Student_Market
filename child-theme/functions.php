<?php
/**
 * Moew Shop Child Theme functions and definitions.
 *
 * @package Moew_Shop_Child
 */

defined( 'ABSPATH' ) || exit;

/**
 * Nạp stylesheet của child theme sau CSS gốc của Astra
 * để các tùy chỉnh trong style.css luôn được ưu tiên.
 */
function moew_shop_child_enqueue_styles() {
	$style_path = get_stylesheet_directory() . '/style.css';
	$version    = file_exists( $style_path )
		? (string) filemtime( $style_path )
		: wp_get_theme()->get( 'Version' );

	wp_enqueue_style(
		'moew-shop-child-style',
		get_stylesheet_uri(),
		array( 'astra-theme-css' ),
		$version
	);
}
add_action( 'wp_enqueue_scripts', 'moew_shop_child_enqueue_styles', 15 );
