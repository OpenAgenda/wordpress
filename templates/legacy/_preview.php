<?php
/**
 * Template part for displaying the preview widget
 *
 * @link https://developer.wordpress.org/themes/basics/template-hierarchy/
 *
 * @var     $atts       Shortcode attributes
 * @package OpenAgenda
 * @deprecated  2.13.0
 */

$permalink             = openagenda_event_permalink( false, false, false, 'oa' === $atts['links'] );
$additional_attributes = 'oa' === $atts['links'] ? 'target="_blank" rel="noopener noreferer"' : '';
?>
<div class="oa-preview-event oa-preview-card">
	<div class="oa-card">
		<?php // Same link as the title below: hidden from keyboard and screen reader users. ?>
		<a class="oa-card-image-link" tabindex="-1" aria-hidden="true" href="<?php echo $permalink; ?>" <?php echo $additional_attributes; ?>>
			<?php openagenda_event_image(); ?>
		</a>
		<div class="oa-card-body">
			<h2 class="oa-event-title oa-card-link">
				<strong>
					<a href="<?php echo $permalink; ?>" <?php echo $additional_attributes; ?>>
						<?php openagenda_field( 'title' ); ?>
					</a>
				</strong>
			</h2>
			<ul class="oa-card-metas oa-list-unstyled">
				<li class="oa-card-meta">
					<?php openagenda_icon( 'month' ); ?>
					<span class="oa-card-range"><?php openagenda_field( 'dateRange' ); ?></span>
				</li>
				<li class="oa-card-meta">
					<?php openagenda_icon( 'location' ); ?>
					<span class="oa-card-location"><?php openagenda_field( 'location.name' ); ?></span>
				</li>
			</ul>
		</div>
	</div>
</div>
