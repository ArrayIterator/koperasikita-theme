<?php
/**
 * Mobile menu strip: the Primary menu as one horizontally
 * scrollable row under the navbar. Mobile only - the desktop
 * bar already shows the Primary menu at 900px and up.
 *
 * Top-level items only: sub-menus have no place in a single
 * horizontal row, so depth 1 keeps the strip one row.
 *
 * @package KoperasiKita
 */
?>

<nav class="kk-menu-strip" aria-label="<?php esc_attr_e( 'Primary', 'koperasikita' ); ?>">
	<?php
	wp_nav_menu(
		array(
			'theme_location' => 'primary',
			'menu_class'     => 'kk-menu-strip-list',
			'container'      => false,
			'fallback_cb'    => 'wp_page_menu',
			'depth'          => 1,
		)
	);
	?>
</nav>
