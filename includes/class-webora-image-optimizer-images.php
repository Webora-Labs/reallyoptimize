<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Webora_Image_Optimizer_Images {

	public function __construct() {
		if ( Webora_Image_Optimizer_Settings::get( 'img_compress' ) || Webora_Image_Optimizer_Settings::get( 'img_webp' ) || Webora_Image_Optimizer_Settings::get( 'img_avif' ) ) {
			add_filter( 'wp_handle_upload', array( $this, 'process_on_upload' ) );

			// Let the server create the image sizes: newer WordPress versions can do it in the browser.
			add_filter( 'wp_client_side_media_processing_enabled', '__return_false' );
		}

		if ( Webora_Image_Optimizer_Settings::get( 'img_lazy_load' ) ) {
			add_filter( 'the_content',        array( $this, 'add_lazy_load' ) );
			add_filter( 'post_thumbnail_html', array( $this, 'add_lazy_load' ) );
		}

		if ( Webora_Image_Optimizer_Settings::get( 'img_add_dimensions' ) ) {
			add_filter( 'the_content',        array( $this, 'add_dimensions' ) );
			add_filter( 'post_thumbnail_html', array( $this, 'add_dimensions' ) );
		}
	}

	// -----------------------------------------------------------------------
	// Upload pipeline
	// -----------------------------------------------------------------------

	public function process_on_upload( $upload ) {
		$mime = isset( $upload['type'] ) ? $upload['type'] : '';

		if ( empty( $upload['file'] ) || ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ), true ) ) {
			return $upload;
		}

		$file    = $upload['file'];
		$quality = (int) Webora_Image_Optimizer_Settings::get( 'img_quality' );
		$max_w   = (int) Webora_Image_Optimizer_Settings::get( 'img_max_width' );
		$max_h   = (int) Webora_Image_Optimizer_Settings::get( 'img_max_height' );

		// 1. Convert to AVIF or WebP. AVIF takes priority.
		if ( in_array( $mime, array( 'image/jpeg', 'image/png' ), true ) ) {
			foreach ( array( 'img_avif' => 'image/avif', 'img_webp' => 'image/webp' ) as $setting => $target ) {
				if ( ! Webora_Image_Optimizer_Settings::get( $setting ) ) {
					continue;
				}
				$saved = Webora_Image_Optimizer_Processor::convert( $file, $mime, $target, $quality, $max_w, $max_h );
				if ( $saved ) {
					wp_delete_file( $file );
					$upload['file'] = $saved['path'];
					$upload['url']  = trailingslashit( dirname( $upload['url'] ) ) . wp_basename( $saved['path'] );
					$upload['type'] = $target;
					return $upload;
				}
			}
		}

		// 2. Keep the format: compress if enabled, resize if the image is too large.
		$compress = Webora_Image_Optimizer_Settings::get( 'img_compress' ) && 'image/gif' !== $mime;
		if ( $compress || Webora_Image_Optimizer_Processor::exceeds( $file, $max_w, $max_h ) ) {
			Webora_Image_Optimizer_Processor::shrink( $file, $mime, $quality, $max_w, $max_h );
		}

		return $upload;
	}

	// -----------------------------------------------------------------------
	// Lazy load
	// -----------------------------------------------------------------------

	public function add_lazy_load( $content ) {
		if ( ! is_string( $content ) || false === strpos( $content, '<img' ) ) {
			return $content;
		}

		return preg_replace_callback(
			'/<img\s[^>]+>/i',
			function ( $matches ) {
				$tag = $matches[0];
				if ( preg_match( '/\sloading=|\sfetchpriority=["\']?high/i', $tag ) ) {
					return $tag;
				}
				return preg_replace( '/^<img\s/i', '<img loading="lazy" ', $tag );
			},
			$content
		);
	}

	// -----------------------------------------------------------------------
	// Add width/height dimensions to images (prevents CLS)
	// -----------------------------------------------------------------------

	public function add_dimensions( $content ) {
		if ( ! is_string( $content ) || false === strpos( $content, '<img' ) ) {
			return $content;
		}

		return preg_replace_callback(
			'/<img\s[^>]+>/i',
			function ( $matches ) {
				$tag = $matches[0];

				// Skip if both dimensions already present.
				$has_w = (bool) preg_match( '/\swidth=/i', $tag );
				$has_h = (bool) preg_match( '/\sheight=/i', $tag );
				if ( $has_w && $has_h ) {
					return $tag;
				}

				// Extract src attribute.
				if ( ! preg_match( '/\ssrc=["\']([^"\']+)["\']/i', $tag, $m ) ) {
					return $tag;
				}

				// Only process local images (no external URLs).
				$src  = strtok( $m[1], '?' );
				$path = self::url_to_path( $src );
				if ( ! $path || false !== strpos( $path, '..' ) || ! file_exists( $path ) ) {
					return $tag;
				}

				$size = wp_getimagesize( $path );
				if ( ! $size || ! $size[0] || ! $size[1] ) {
					return $tag;
				}

				// With one dimension set, calculate the other to keep the proportions.
				$width  = (int) $size[0];
				$height = (int) $size[1];
				if ( $has_w || $has_h ) {
					if ( ! preg_match( '/\s(?:width|height)=["\']?(\d+)["\'\s\/>]/i', $tag, $known ) || ! (int) $known[1] ) {
						return $tag;
					}
					if ( $has_w ) {
						$height = (int) round( $known[1] * $size[1] / $size[0] );
					} else {
						$width = (int) round( $known[1] * $size[0] / $size[1] );
					}
				}

				$attributes = ( $has_w ? '' : 'width="' . $width . '" ' ) . ( $has_h ? '' : 'height="' . $height . '" ' );
				$tag        = preg_replace( '/^<img\s/i', '<img ' . $attributes, $tag );

				return $tag;
			},
			$content
		);
	}

	// -----------------------------------------------------------------------
	// URL → filesystem path
	// -----------------------------------------------------------------------

	private static function url_to_path( $url ) {
		$url = strtok( $url, '?' );

		if ( strpos( $url, '//' ) === 0 ) {
			$url = 'https:' . $url;
		}

		$content_url = content_url();
		if ( strpos( $url, $content_url ) === 0 ) {
			return WP_CONTENT_DIR . substr( $url, strlen( $content_url ) );
		}

		$site_url = site_url();
		if ( strpos( $url, $site_url ) === 0 ) {
			return ABSPATH . substr( $url, strlen( $site_url ) + 1 );
		}

		if ( strpos( $url, '/' ) === 0 ) {
			return untrailingslashit( ABSPATH ) . $url;
		}

		return null;
	}
}
