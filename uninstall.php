<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'webora_image_optimizer_settings' );
delete_post_meta_by_key( '_webora_optimized' );
delete_post_meta_by_key( '_webora_replaced_files' );
