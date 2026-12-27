=== Webora Image Optimizer ===
Contributors: yevhenbulba
Tags: image optimization, webp, avif, compress, lazy load
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lightweight image optimization plugin for WordPress. Compress, convert to AVIF and WebP, lazy load, and bulk optimize.

== Description ==

Webora Image Optimizer is a lightweight image optimization plugin for WordPress.

**Features:**

* Compress JPEG, PNG and WebP images on upload with the image library of your server (GD or Imagick).
* Convert JPEG and PNG images to AVIF on upload. Requires WordPress 6.5 or newer and GD or Imagick with AVIF support.
* Convert JPEG and PNG images to WebP on upload.
* Add loading="lazy" attribute to images for deferred loading.
* Automatically add width and height attributes to images to prevent layout shift.
* Resize oversized images on upload to configurable maximum dimensions.
* Bulk optimize existing JPEG and PNG images in your media library, with optional conversion to WebP.

All processing happens on your server; images are not sent anywhere. Every feature is off until you enable it. A result is kept only when it is smaller than the original or when the image had to be resized, and animated images are left as they are.

== Installation ==

1. Upload the "webora-image-optimizer" folder to /wp-content/plugins/.
2. Activate the plugin through the Plugins menu in WordPress.
3. Go to Settings, then Webora Image Optimizer to configure.

== Frequently Asked Questions ==

= AVIF conversion is not available. What should I do? =
AVIF requires WordPress 6.5 or newer and GD or Imagick with AVIF support. The Image Optimization tab shows whether your server supports it. Ask your host to enable it, or use WebP.

= Does the plugin keep the original images? =
On upload the original is replaced by the optimized image. Bulk compression replaces files in place. Bulk conversion to WebP keeps the old files, so links in existing content continue to work; they are removed when you delete the image from the media library. Back up your uploads folder before a bulk run.

= Why was an image not converted? =
The converted file was not smaller, the image is animated, or your server does not support the format.

== Changelog ==

= 1.0.0 =
* Initial release.
* Image compression on upload with GD or Imagick.
* AVIF and WebP conversion.
* Lazy load images.
* Auto width and height attributes for layout shift prevention.
* Resize oversized images on upload.
* Bulk optimize existing media library.
