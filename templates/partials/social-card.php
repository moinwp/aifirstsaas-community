<?php
/**
 * Social feed card partial.
 *
 * Expected variables:
 *   $post          (array) Row from community_posts table.
 *   $heading_level (string) Optional, default 'h3'.
 *   $card_context  (string) Optional: 'pulse', 'slider', or 'admin_preview'.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $post ) || ! is_array( $post ) ) {
	return;
}

$heading_level = ! empty( $heading_level ) ? $heading_level : 'h3';
$card_context  = ! empty( $card_context ) ? $card_context : 'pulse';
$allowed_h     = array( 'h2', 'h3', 'h4', 'h5', 'h6' );
if ( ! in_array( $heading_level, $allowed_h, true ) ) {
	$heading_level = 'h3';
}

$platform      = $post['platform'];
$site_name     = $post['site_name'] ?? null;
$icon_file     = AIFirst_Community_Posts_Query::get_platform_icon_file( $platform );
$icon_path     = AIFIRST_COMMUNITY_PATH . 'assets/icons/' . $icon_file;
$icon_svg      = '';
if ( file_exists( $icon_path ) ) {
	$icon_svg = file_get_contents( $icon_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	$icon_svg = wp_kses( $icon_svg, array(
		'svg'      => array( 'viewbox' => array(), 'xmlns' => array(), 'fill' => array(), 'stroke' => array(), 'stroke-width' => array(), 'stroke-linecap' => array(), 'stroke-linejoin' => array(), 'width' => array(), 'height' => array(), 'class' => array(), 'role' => array(), 'aria-hidden' => array() ),
		'path'     => array( 'd' => array(), 'fill' => array(), 'fill-rule' => array(), 'clip-rule' => array(), 'stroke' => array(), 'stroke-width' => array(), 'stroke-linecap' => array(), 'stroke-linejoin' => array() ),
		'circle'   => array( 'cx' => array(), 'cy' => array(), 'r' => array(), 'fill' => array(), 'stroke' => array(), 'stroke-width' => array() ),
		'rect'     => array( 'x' => array(), 'y' => array(), 'width' => array(), 'height' => array(), 'rx' => array(), 'ry' => array(), 'fill' => array(), 'stroke' => array(), 'stroke-width' => array() ),
		'line'     => array( 'x1' => array(), 'y1' => array(), 'x2' => array(), 'y2' => array(), 'stroke' => array(), 'stroke-width' => array(), 'stroke-linecap' => array() ),
		'polyline' => array( 'points' => array(), 'fill' => array(), 'stroke' => array(), 'stroke-width' => array(), 'stroke-linecap' => array(), 'stroke-linejoin' => array() ),
		'polygon'  => array( 'points' => array(), 'fill' => array(), 'stroke' => array(), 'stroke-width' => array() ),
		'g'        => array( 'fill' => array(), 'stroke' => array(), 'transform' => array() ),
	) );
}

$display_name   = AIFirst_Community_Posts_Query::get_platform_name( $platform, $site_name );
$is_editor_pick = ! empty( $post['is_editor_pick'] );
$post_url       = esc_url( $post['post_url'] );
$title          = esc_html( $post['title'] ?: __( '(untitled)', 'aifirstsaas-community' ) );

// YouTube thumbnail: only from i.ytimg.com.
$thumbnail_url = '';
if ( 'youtube' === $platform && ! empty( $post['source_metadata'] ) ) {
	$meta = json_decode( $post['source_metadata'], true );
	if ( is_array( $meta ) && ! empty( $meta['thumbnail_url'] ) ) {
		$thumb = esc_url( $meta['thumbnail_url'] );
		if ( str_starts_with( $thumb, 'https://i.ytimg.com/' ) ) {
			$thumbnail_url = $thumb;
		}
	}
}

// Tool logo: first matched tool's logo and link (internal).
$tool_logo_url  = '';
$tool_logo_alt  = '';
$tool_logo_link = '';
if ( 'admin_preview' !== $card_context && class_exists( 'AIFirst_Community_Core_Bridge' ) && AIFirst_Community_Core_Bridge::core_table_exists() ) {
	global $wpdb;
	$pt_table = $wpdb->prefix . 'aifirst_community_post_tools';
	$tool_id  = $wpdb->get_var( $wpdb->prepare(
		"SELECT tool_id FROM {$pt_table} WHERE post_id = %d ORDER BY tool_id ASC LIMIT 1",
		(int) $post['post_id']
	) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( $tool_id ) {
		$tool = AIFirst_Community_Core_Bridge::get_tool_by_post_id( (int) $tool_id );
		if ( $tool && 'publish' === $tool['post_status'] && '' !== $tool['logo_url'] ) {
			$tool_logo_url  = esc_url( $tool['logo_url'] );
			$tool_logo_alt  = esc_attr( $tool['title'] );
			$tool_logo_link = esc_url( get_permalink( $tool['post_id'] ) );
		}
	}
}
$raw_snippet   = $post['snippet'];

// Hide snippet when it starts with the same text as the title.
if ( '' !== $raw_snippet && '' !== $post['title'] ) {
	$title_norm   = mb_strtolower( trim( $post['title'] ) );
	$snippet_norm = mb_strtolower( trim( $raw_snippet ) );
	if ( str_starts_with( $snippet_norm, $title_norm ) ) {
		$raw_snippet = '';
	}
}
$snippet = esc_html( $raw_snippet );
$raw_name   = $post['author_name'];
$raw_handle = $post['author_handle'];
$author_url = esc_url( $post['author_url'] );

// Deduplicate: if name equals handle (ignoring @ and case), show once as @handle.
$norm_name   = strtolower( ltrim( $raw_name, '@' ) );
$norm_handle = strtolower( ltrim( $raw_handle, '@' ) );
if ( '' !== $norm_name && $norm_name === $norm_handle ) {
	$raw_name   = '';
	$raw_handle = str_starts_with( $raw_handle, '@' ) ? $raw_handle : '@' . $raw_handle;
}

$author_name   = esc_html( $raw_name );
$author_handle = esc_html( $raw_handle );

// Time display: relative if < 30 days, date otherwise.
$time_display = '';
$time_iso     = '';
if ( ! empty( $post['posted_at'] ) && ! str_starts_with( $post['posted_at'], '0000' ) ) {
	$posted_ts = strtotime( $post['posted_at'] );
	$now_ts    = current_time( 'timestamp', true );
	$age_days  = ( $now_ts - $posted_ts ) / DAY_IN_SECONDS;
	$time_iso  = gmdate( 'c', $posted_ts );

	if ( $age_days < 30 ) {
		/* translators: %s: human time diff */
		$time_display = sprintf( esc_html__( '%s ago', 'aifirstsaas-community' ), esc_html( human_time_diff( $posted_ts, $now_ts ) ) );
	} else {
		$time_display = esc_html( date_i18n( 'j M Y', $posted_ts ) );
	}
}

// CTA text: "View on {Platform}" or "View on {site name}" for web posts.
/* translators: %s: platform name */
$cta_text = sprintf( esc_html__( 'View on %s', 'aifirstsaas-community' ), esc_html( $display_name ) );
?>

<article class="aifirst-social-card aifirst-social-card--<?php echo esc_attr( $platform ); ?>">

	<?php if ( $thumbnail_url ) : ?>
		<a class="aifirst-social-card__thumb" href="<?php echo $post_url; ?>" rel="nofollow noopener external" target="_blank">
			<img src="<?php echo $thumbnail_url; ?>" width="640" height="360" alt="<?php echo $title; ?>" loading="lazy" decoding="async" />
		</a>
	<?php endif; ?>

	<header class="aifirst-social-card__meta">
		<span class="aifirst-social-card__platform">
			<?php if ( 'web' === $platform && $site_name ) : ?>
				<span class="aifirst-social-card__site-badge" aria-hidden="true"><?php echo esc_html( mb_strtoupper( mb_substr( $site_name, 0, 1 ) ) ); ?></span>
			<?php elseif ( $icon_svg ) : ?>
				<span class="platform-icon" aria-hidden="true"><?php echo $icon_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sanitized above ?></span>
			<?php endif; ?>
			<?php echo esc_html( $display_name ); ?>
		</span>
		<?php if ( $is_editor_pick ) : ?>
			<span class="aifirst-social-card__pick"><?php esc_html_e( "Editor's pick", 'aifirstsaas-community' ); ?></span>
		<?php endif; ?>
		<?php if ( $time_display ) : ?>
			<time class="aifirst-social-card__time" datetime="<?php echo esc_attr( $time_iso ); ?>"><?php echo $time_display; ?></time>
		<?php endif; ?>
	</header>

	<<?php echo $heading_level; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- validated above ?> class="aifirst-social-card__title"><?php echo $title; ?></<?php echo $heading_level; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>

	<?php if ( $author_name || $author_handle ) : ?>
		<p class="aifirst-social-card__author">
			<?php if ( $tool_logo_url ) : ?>
				<a class="aifirst-social-card__tool-badge" href="<?php echo $tool_logo_link; ?>"><img src="<?php echo $tool_logo_url; ?>" width="24" height="24" alt="<?php echo $tool_logo_alt; ?>" loading="lazy" decoding="async" /></a>
			<?php endif; ?>
			<?php if ( $author_name && $author_url ) : ?>
				<a href="<?php echo $author_url; ?>" rel="nofollow noopener external" target="_blank"><?php echo $author_name; ?></a>
			<?php elseif ( $author_name ) : ?>
				<?php echo $author_name; ?>
			<?php endif; ?>
			<?php if ( $author_handle ) : ?>
				<span class="aifirst-social-card__handle"><?php echo $author_handle; ?></span>
			<?php endif; ?>
		</p>
	<?php endif; ?>

	<?php if ( $snippet ) : ?>
		<p class="aifirst-social-card__snippet"><?php echo $snippet; ?></p>
	<?php endif; ?>

	<footer class="aifirst-social-card__footer">
		<a class="aifirst-social-card__cta" href="<?php echo $post_url; ?>" rel="nofollow noopener external" target="_blank">
			<?php echo $cta_text; ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'aifirstsaas-community' ); ?></span>
		</a>
<?php
// Raw values for hook consumers; $post is the full DB row.
do_action( 'aifirst_community_card_footer', (int) $post['post_id'], $post['title'], $post['post_url'], $post, $card_context );
?>
	</footer>

</article>
