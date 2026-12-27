<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET param for tab navigation, not form processing.
$webora_image_optimizer_active_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'images';
$webora_image_optimizer_tabs = array(
	'images' => __( 'Image Optimization', 'webora-image-optimizer' ),
	'bulk'   => __( 'Bulk Optimize', 'webora-image-optimizer' ),
);
?>
<div class="wrap webora-optimize-wrap">
	<h1><?php esc_html_e( 'Webora Image Optimizer', 'webora-image-optimizer' ); ?></h1>

	<nav class="nav-tab-wrapper">
		<?php foreach ( $webora_image_optimizer_tabs as $webora_image_optimizer_slug => $webora_image_optimizer_label ) : ?>
			<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'webora-image-optimizer', 'tab' => $webora_image_optimizer_slug ), admin_url( 'options-general.php' ) ) ); ?>"
			   class="nav-tab <?php echo $webora_image_optimizer_active_tab === $webora_image_optimizer_slug ? 'nav-tab-active' : ''; ?>">
				<?php echo esc_html( $webora_image_optimizer_label ); ?>
			</a>
		<?php endforeach; ?>
	</nav>

	<form method="post" action="">
		<?php wp_nonce_field( 'webora_image_optimizer_save', 'webora_image_optimizer_nonce' ); ?>
		<input type="hidden" name="webora_image_optimizer_tab" value="<?php echo esc_attr( $webora_image_optimizer_active_tab ); ?>" />

		<?php if ( 'images' === $webora_image_optimizer_active_tab ) : ?>
		<div class="webora-tab-panel">

			<div class="webora-card">
				<h2><?php esc_html_e( 'Compression', 'webora-image-optimizer' ); ?></h2>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Enable Compression', 'webora-image-optimizer' ); ?></th>
						<td>
							<label class="webora-toggle">
								<input type="checkbox" name="img_compress" value="1"
									<?php checked( $settings['img_compress'] ); ?> id="img_compress" />
								<span class="webora-toggle__slider"></span>
							</label>
							<p class="description"><?php esc_html_e( 'Compress images on upload to reduce file size.', 'webora-image-optimizer' ); ?></p>
						</td>
					</tr>
					<tr class="webora-depends-on-compress">
						<th scope="row">
							<label for="img_quality"><?php esc_html_e( 'Quality', 'webora-image-optimizer' ); ?></label>
						</th>
						<td>
							<div class="webora-quality-row">
								<input type="range" id="img_quality_range" min="1" max="100"
									value="<?php echo esc_attr( $settings['img_quality'] ); ?>"
									class="webora-range" />
								<input type="number" name="img_quality" id="img_quality" min="1" max="100"
									value="<?php echo esc_attr( $settings['img_quality'] ); ?>"
									class="small-text" />
								<span>%</span>
							</div>
							<p class="description"><?php esc_html_e( 'Image quality for JPEG, WebP and AVIF (1-100). Recommended: 80-90.', 'webora-image-optimizer' ); ?></p>
						</td>
					</tr>
				</table>
			</div>

			<div class="webora-card">
				<h2><?php esc_html_e( 'Next-Gen Formats', 'webora-image-optimizer' ); ?></h2>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Convert to AVIF', 'webora-image-optimizer' ); ?></th>
						<td>
							<label class="webora-toggle">
								<input type="checkbox" name="img_avif" value="1"
									<?php checked( $settings['img_avif'] ); ?> />
								<span class="webora-toggle__slider"></span>
							</label>
							<p class="description">
								<?php esc_html_e( 'Convert JPEG/PNG to AVIF on upload. Usually smaller than WebP. Takes priority over WebP if both enabled.', 'webora-image-optimizer' ); ?>
								<?php if ( ! Webora_Image_Optimizer_Processor::supports( 'image/avif' ) ) : ?>
									<br><strong class="webora-warning"><?php esc_html_e( 'Your server does not support AVIF (WordPress 6.5+ and GD or Imagick with AVIF are required).', 'webora-image-optimizer' ); ?></strong>
								<?php else : ?>
									<br><span class="webora-badge webora-badge--ok"><?php esc_html_e( 'AVIF supported', 'webora-image-optimizer' ); ?></span>
								<?php endif; ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Convert to WebP', 'webora-image-optimizer' ); ?></th>
						<td>
							<label class="webora-toggle">
								<input type="checkbox" name="img_webp" value="1"
									<?php checked( $settings['img_webp'] ); ?> />
								<span class="webora-toggle__slider"></span>
							</label>
							<p class="description">
								<?php esc_html_e( 'Automatically convert JPEG and PNG images to WebP on upload.', 'webora-image-optimizer' ); ?>
								<?php if ( ! Webora_Image_Optimizer_Processor::supports( 'image/webp' ) ) : ?>
									<br><strong class="webora-warning"><?php esc_html_e( 'Your server does not support WebP (GD or Imagick with WebP is required).', 'webora-image-optimizer' ); ?></strong>
								<?php endif; ?>
							</p>
						</td>
					</tr>
				</table>
			</div>

			<div class="webora-card">
				<h2><?php esc_html_e( 'Loading and Dimensions', 'webora-image-optimizer' ); ?></h2>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Lazy Load Images', 'webora-image-optimizer' ); ?></th>
						<td>
							<label class="webora-toggle">
								<input type="checkbox" name="img_lazy_load" value="1"
									<?php checked( $settings['img_lazy_load'] ); ?> />
								<span class="webora-toggle__slider"></span>
							</label>
							<p class="description"><?php esc_html_e( 'Add loading="lazy" to images in content, except the ones WordPress marks as high priority.', 'webora-image-optimizer' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Add Width and Height', 'webora-image-optimizer' ); ?></th>
						<td>
							<label class="webora-toggle">
								<input type="checkbox" name="img_add_dimensions" value="1"
									<?php checked( $settings['img_add_dimensions'] ); ?> />
								<span class="webora-toggle__slider"></span>
							</label>
							<p class="description"><?php esc_html_e( 'Add width and height attributes to local images that are missing them. Prevents layout shift (CLS).', 'webora-image-optimizer' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Max Dimensions', 'webora-image-optimizer' ); ?></th>
						<td>
							<label>
								<?php esc_html_e( 'Width', 'webora-image-optimizer' ); ?>
								<input type="number" name="img_max_width" min="100" max="9999"
									value="<?php echo esc_attr( $settings['img_max_width'] ); ?>"
									class="small-text" /> px
							</label>
							&nbsp;&nbsp;
							<label>
								<?php esc_html_e( 'Height', 'webora-image-optimizer' ); ?>
								<input type="number" name="img_max_height" min="100" max="9999"
									value="<?php echo esc_attr( $settings['img_max_height'] ); ?>"
									class="small-text" /> px
							</label>
							<p class="description"><?php esc_html_e( 'Larger images are resized on upload when compression or conversion is enabled.', 'webora-image-optimizer' ); ?></p>
						</td>
					</tr>
				</table>
			</div>

		</div>
		<?php endif; ?>

		<?php if ( 'bulk' === $webora_image_optimizer_active_tab ) :
			$webora_image_optimizer_bulk_total = Webora_Image_Optimizer_Bulk::count_total();
			$webora_image_optimizer_bulk_done  = Webora_Image_Optimizer_Bulk::count_done();
			$webora_image_optimizer_bulk_pct   = $webora_image_optimizer_bulk_total > 0 ? round( $webora_image_optimizer_bulk_done / $webora_image_optimizer_bulk_total * 100 ) : 0;
		?>
		<div class="webora-tab-panel">

			<div class="webora-card">
				<h2><?php esc_html_e( 'Bulk Image Optimization', 'webora-image-optimizer' ); ?></h2>

				<div class="webora-bulk-stats">
					<div class="webora-stat">
						<span class="webora-stat__value" id="webora-bulk-total"><?php echo (int) $webora_image_optimizer_bulk_total; ?></span>
						<span class="webora-stat__label"><?php esc_html_e( 'Total images', 'webora-image-optimizer' ); ?></span>
					</div>
					<div class="webora-stat">
						<span class="webora-stat__value" id="webora-bulk-done"><?php echo (int) $webora_image_optimizer_bulk_done; ?></span>
						<span class="webora-stat__label"><?php esc_html_e( 'Optimized', 'webora-image-optimizer' ); ?></span>
					</div>
					<div class="webora-stat">
						<span class="webora-stat__value" id="webora-bulk-remaining"><?php echo (int) max( 0, $webora_image_optimizer_bulk_total - $webora_image_optimizer_bulk_done ); ?></span>
						<span class="webora-stat__label"><?php esc_html_e( 'Remaining', 'webora-image-optimizer' ); ?></span>
					</div>
				</div>

				<div class="webora-progress-wrap">
					<div class="webora-progress">
						<div class="webora-progress__bar" id="webora-progress-bar" style="width:<?php echo (int) $webora_image_optimizer_bulk_pct; ?>%"></div>
					</div>
					<span class="webora-progress__pct" id="webora-progress-pct"><?php echo (int) $webora_image_optimizer_bulk_pct; ?>%</span>
				</div>

				<p class="description">
					<?php esc_html_e( 'Uses the quality setting. With WebP enabled, images are converted and the old files stay for links in existing content; otherwise files are compressed in place. Compression cannot be undone, so back up your uploads folder first.', 'webora-image-optimizer' ); ?>
				</p>

				<div class="webora-bulk-options">
					<label>
						<input type="checkbox" id="webora-skip-done" checked />
						<?php esc_html_e( 'Skip already optimized images', 'webora-image-optimizer' ); ?>
					</label>
				</div>

				<div class="webora-bulk-actions">
					<button type="button" class="button button-primary" id="webora-bulk-start">
						<?php esc_html_e( 'Start Optimization', 'webora-image-optimizer' ); ?>
					</button>
					<button type="button" class="button" id="webora-bulk-pause" style="display:none">
						<?php esc_html_e( 'Pause', 'webora-image-optimizer' ); ?>
					</button>
					<button type="button" class="button" id="webora-bulk-reset">
						<?php esc_html_e( 'Reset Marks', 'webora-image-optimizer' ); ?>
					</button>
					<span class="webora-bulk-status" id="webora-bulk-status"></span>
				</div>
			</div>

			<div class="webora-card">
				<h2><?php esc_html_e( 'Log', 'webora-image-optimizer' ); ?></h2>
				<div class="webora-log" id="webora-bulk-log">
					<p class="webora-log__empty"><?php esc_html_e( 'Log will appear here during processing.', 'webora-image-optimizer' ); ?></p>
				</div>
			</div>

		</div>
		<?php endif; ?>

		<?php if ( 'bulk' !== $webora_image_optimizer_active_tab ) : ?>
			<?php submit_button( __( 'Save Settings', 'webora-image-optimizer' ) ); ?>
		<?php endif; ?>
	</form>
</div>
