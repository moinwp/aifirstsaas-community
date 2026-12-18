<?php
/**
 * Template partial: Community Pulse section on tool pages.
 *
 * Variables available (set by AIFirst_Community_Render::render_section):
 *   $links         array  Active community links for the tool.
 *   $last_reviewed string Most recent last_reviewed date (Y-m-d) or null.
 *   $settings      array  Plugin settings from wp_options.
 *
 * @package AIFirstSaaS_Community
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$section_title    = $settings['section_title'] ?? __( 'Community Discussion', 'aifirstsaas-community' );
$section_subtitle = $settings['section_subtitle'] ?? __( 'Where people are talking about this tool', 'aifirstsaas-community' );
?>

<section class="aifirst-community-pulse" aria-labelledby="community-heading">
	<h2 id="community-heading"><?php echo esc_html( $section_title ); ?></h2>
	<p class="aifirst-community-subtitle"><?php echo esc_html( $section_subtitle ); ?></p>

	<ul class="aifirst-community-links">
		<?php foreach ( $links as $link ) :
			$platform = AIFirst_Community_Platforms::get( $link['platform'] );
			if ( ! $platform ) {
				continue;
			}
			$icon_svg = AIFirst_Community_Platforms::get_icon_svg_safe( $link['platform'] );
			$label    = ! empty( $link['label'] ) ? $link['label'] : $platform['default_label'];
			?>
			<li class="aifirst-community-link aifirst-community-link--<?php echo esc_attr( $link['platform'] ); ?>">
				<a href="<?php echo esc_url( $link['url'] ); ?>" rel="nofollow noopener external" target="_blank">
					<span class="platform-icon" aria-hidden="true"><?php echo $icon_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sanitised by get_icon_svg_safe ?></span>
					<span class="platform-label"><?php echo esc_html( $label ); ?></span>
					<?php if ( ! empty( $link['description'] ) ) : ?>
						<span class="platform-description"><?php echo esc_html( $link['description'] ); ?></span>
					<?php endif; ?>
				</a>
			</li>
		<?php endforeach; ?>
	</ul>

	<?php if ( $last_reviewed ) : ?>
		<p class="aifirst-community-meta">
			<?php
			printf(
				/* translators: %s: date the community links were last curated */
				esc_html__( 'Links curated %s', 'aifirstsaas-community' ),
				esc_html( date_i18n( get_option( 'date_format' ), strtotime( $last_reviewed ) ) )
			);
			?>
		</p>
	<?php endif; ?>
</section>
