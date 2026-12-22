<?php
/**
 * Social feed card partial.
 *
 * Expected variables: $post (array row from community_posts table).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $post ) || ! is_array( $post ) ) {
	return;
}

$platform  = $post['platform'];
$site_name = $post['site_name'] ?? null;
$icon_file = AIFirst_Community_Posts_Query::get_platform_icon_file( $platform );
$icon_path = AIFIRST_COMMUNITY_PATH . 'assets/icons/' . $icon_file;
$icon_svg  = '';
if ( file_exists( $icon_path ) ) {
	$icon_svg = file_get_contents( $icon_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	$icon_svg = wp_kses( $icon_svg, array(
		'svg'    => array( 'viewbox' => array(), 'xmlns' => array(), 'fill' => array(), 'width' => array(), 'height' => array(), 'class' => array(), 'role' => array(), 'aria-hidden' => array() ),
		'path'   => array( 'd' => array(), 'fill' => array(), 'fill-rule' => array(), 'clip-rule' => array(), 'stroke' => array(), 'stroke-width' => array(), 'stroke-linecap' => array(), 'stroke-linejoin' => array() ),
		'circle' => array( 'cx' => array(), 'cy' => array(), 'r' => array(), 'fill' => array(), 'stroke' => array(), 'stroke-width' => array() ),
		'rect'   => array( 'x' => array(), 'y' => array(), 'width' => array(), 'height' => array(), 'rx' => array(), 'ry' => array(), 'fill' => array(), 'stroke' => array(), 'stroke-width' => array() ),
		'line'   => array( 'x1' => array(), 'y1' => array(), 'x2' => array(), 'y2' => array(), 'stroke' => array(), 'stroke-width' => array(), 'stroke-linecap' => array() ),
		'polyline' => array( 'points' => array(), 'fill' => array(), 'stroke' => array(), 'stroke-width' => array(), 'stroke-linecap' => array(), 'stroke-linejoin' => array() ),
		'polygon' => array( 'points' => array(), 'fill' => array(), 'stroke' => array(), 'stroke-width' => array() ),
		'g'      => array( 'fill' => array(), 'stroke' => array(), 'transform' => array() ),
	) );
}

$display_name = AIFirst_Community_Posts_Query::get_platform_name( $platform, $site_name );
$post_url     = esc_url( $post['post_url'] );
$title        = esc_html( $post['title'] ?: __( '(untitled)', 'aifirstsaas-community' ) );
$snippet      = esc_html( $post['snippet'] );
$author_name  = esc_html( $post['author_name'] );
$author_url   = esc_url( $post['author_url'] );
$author_tier  = $post['author_tier'];

$time_ago = '';
if ( ! empty( $post['posted_at'] ) && ! str_starts_with( $post['posted_at'], '0000' ) ) {
	$time_ago = human_time_diff( strtotime( $post['posted_at'] ), current_time( 'timestamp', true ) );
}

$eng_parts = array();
if ( ! empty( $post['eng_primary'] ) ) {
	$eng_parts[] = number_format_i18n( (int) $post['eng_primary'] );
}
if ( ! empty( $post['eng_comments'] ) ) {
	/* translators: %s: comment count */
	$eng_parts[] = sprintf( __( '%s comments', 'aifirstsaas-community' ), number_format_i18n( (int) $post['eng_comments'] ) );
}
?>

<article class="aifirst-social-card"
	data-platform="<?php echo esc_attr( $platform ); ?>"
	data-tier="<?php echo esc_attr( strtolower( $author_tier ) ); ?>">

	<div class="aifirst-social-card__header">
		<?php if ( $icon_svg ) : ?>
			<span class="aifirst-social-card__icon" aria-hidden="true"><?php echo $icon_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sanitized above ?></span>
		<?php endif; ?>
		<span class="aifirst-social-card__platform"><?php echo esc_html( $display_name ); ?></span>
		<?php if ( (int) $post['is_pinned'] ) : ?>
			<span class="aifirst-social-card__pinned" title="<?php esc_attr_e( 'Pinned', 'aifirstsaas-community' ); ?>">&#x1F4CC;</span>
		<?php endif; ?>
	</div>

	<h3 class="aifirst-social-card__title">
		<a href="<?php echo $post_url; ?>" target="_blank" rel="noopener noreferrer"><?php echo $title; ?></a>
	</h3>

	<?php if ( $snippet ) : ?>
		<p class="aifirst-social-card__snippet"><?php echo $snippet; ?></p>
	<?php endif; ?>

	<div class="aifirst-social-card__meta">
		<?php if ( $author_name ) : ?>
			<span class="aifirst-social-card__author">
				<?php if ( $author_url ) : ?>
					<a href="<?php echo $author_url; ?>" target="_blank" rel="noopener noreferrer"><?php echo $author_name; ?></a>
				<?php else : ?>
					<?php echo $author_name; ?>
				<?php endif; ?>
			</span>
		<?php endif; ?>

		<?php if ( $time_ago ) : ?>
			<time class="aifirst-social-card__time"
				datetime="<?php echo esc_attr( $post['posted_at'] ); ?>"
				title="<?php echo esc_attr( date_i18n( 'Y-m-d H:i', strtotime( $post['posted_at'] ) ) ); ?>">
				<?php
				/* translators: %s: human time diff */
				printf( esc_html__( '%s ago', 'aifirstsaas-community' ), esc_html( $time_ago ) );
				?>
			</time>
		<?php endif; ?>

		<?php if ( $eng_parts ) : ?>
			<span class="aifirst-social-card__engagement"><?php echo esc_html( implode( ' · ', $eng_parts ) ); ?></span>
		<?php endif; ?>
	</div>

</article>
