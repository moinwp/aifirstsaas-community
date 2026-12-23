<?php
/**
 * Phase 2 social feed view for /pulse/.
 *
 * Filters (GET form, works without JS), result count, 3/2/1 card grid,
 * 24 per page with numbered pagination.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended
$f_platform = sanitize_key( wp_unslash( $_GET['platform'] ?? '' ) );
$f_feature  = sanitize_key( wp_unslash( $_GET['feature'] ?? '' ) );
$f_time     = sanitize_key( wp_unslash( $_GET['time'] ?? '' ) );
$f_sort     = sanitize_key( wp_unslash( $_GET['sort'] ?? '' ) );
// phpcs:enable

$paged    = max( 1, (int) get_query_var( 'paged', 1 ) );
$per_page = 24;

$has_filters = ( '' !== $f_platform || '' !== $f_feature || '' !== $f_time || '' !== $f_sort );
$apply_caps  = ( '' === $f_platform );

$result = AIFirst_Community_Feed_Query::get( array(
	'platform'   => $f_platform,
	'feature'    => $f_feature,
	'time'       => $f_time ?: 'all',
	'sort'       => $f_sort ?: 'newest',
	'per_page'   => $per_page,
	'page'       => $paged,
	'apply_caps' => $apply_caps,
) );

$posts       = $result['posts'];
$total       = $result['total'];
$total_pages = $result['pages'];

$active_platforms = AIFirst_Community_Feed_Query::get_active_platforms();
$active_features  = AIFirst_Community_Feed_Query::get_active_features();

$settings = get_option( 'aifirst_community_feed_settings', array() );

$base_url = home_url( '/pulse/' );
?>

<div class="aifirst-community-landing">
	<div class="aifirst-community-landing__inner">

		<nav class="aifirst-community-breadcrumbs" aria-label="<?php esc_attr_e( 'Breadcrumb', 'aifirstsaas-community' ); ?>">
			<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Home', 'aifirstsaas-community' ); ?></a>
			<span class="aifirst-community-breadcrumbs__sep" aria-hidden="true">/</span>
			<span aria-current="page"><?php esc_html_e( 'AI Pulse', 'aifirstsaas-community' ); ?></span>
		</nav>

		<header class="aifirst-community-landing__header">
			<h1><?php esc_html_e( 'AI Pulse', 'aifirstsaas-community' ); ?></h1>
			<?php
			$pulse_intro = $settings['pulse_intro'] ?? '';
			if ( '' === $pulse_intro ) {
				$pulse_intro = __( 'What builders, founders and users are saying about AI SaaS tools right now, gathered from across the web.', 'aifirstsaas-community' );
			}
			?>
			<p class="aifirst-community-landing__intro">
				<?php echo esc_html( $pulse_intro ); ?>
			</p>
		</header>

		<?php
		$published_count = AIFirst_Community_Feed_Query::count_published();
		if ( 0 === $published_count ) :
		?>
			<p class="aifirst-community-landing__empty">
				<?php esc_html_e( 'AI Pulse posts are on the way. Check back soon.', 'aifirstsaas-community' ); ?>
			</p>
		<?php else : ?>

			<form class="aifirst-pulse-filters" method="get" action="<?php echo esc_url( $base_url ); ?>">

				<?php if ( ! empty( $active_platforms ) ) : ?>
					<fieldset class="aifirst-pulse-filters__chips">
						<legend class="screen-reader-text"><?php esc_html_e( 'Filter by platform', 'aifirstsaas-community' ); ?></legend>
						<label class="aifirst-chip <?php echo '' === $f_platform ? 'aifirst-chip--active' : ''; ?>">
							<input type="radio" name="platform" value="" <?php checked( '', $f_platform ); ?> class="screen-reader-text" />
							<?php esc_html_e( 'All', 'aifirstsaas-community' ); ?>
						</label>
						<?php foreach ( $active_platforms as $plat_slug ) : ?>
							<label class="aifirst-chip <?php echo $f_platform === $plat_slug ? 'aifirst-chip--active' : ''; ?>">
								<input type="radio" name="platform" value="<?php echo esc_attr( $plat_slug ); ?>" <?php checked( $f_platform, $plat_slug ); ?> class="screen-reader-text" />
								<?php echo esc_html( AIFirst_Community_Posts_Query::get_platform_name( $plat_slug ) ); ?>
							</label>
						<?php endforeach; ?>
					</fieldset>
				<?php endif; ?>

				<div class="aifirst-pulse-filters__selects">
					<?php if ( ! empty( $active_features ) ) : ?>
						<select name="feature" aria-label="<?php esc_attr_e( 'AI feature', 'aifirstsaas-community' ); ?>">
							<option value=""><?php esc_html_e( 'All features', 'aifirstsaas-community' ); ?></option>
							<?php foreach ( $active_features as $feat ) : ?>
								<option value="<?php echo esc_attr( $feat['slug'] ); ?>" <?php selected( $f_feature, $feat['slug'] ); ?>>
									<?php echo esc_html( $feat['name'] ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					<?php endif; ?>

					<select name="time" aria-label="<?php esc_attr_e( 'Time range', 'aifirstsaas-community' ); ?>">
						<option value="" <?php selected( $f_time, '' ); ?>><?php esc_html_e( 'All time', 'aifirstsaas-community' ); ?></option>
						<option value="7d" <?php selected( $f_time, '7d' ); ?>><?php esc_html_e( 'Last 7 days', 'aifirstsaas-community' ); ?></option>
						<option value="30d" <?php selected( $f_time, '30d' ); ?>><?php esc_html_e( 'Last 30 days', 'aifirstsaas-community' ); ?></option>
						<option value="older" <?php selected( $f_time, 'older' ); ?>><?php esc_html_e( 'Older', 'aifirstsaas-community' ); ?></option>
					</select>

					<select name="sort" aria-label="<?php esc_attr_e( 'Sort order', 'aifirstsaas-community' ); ?>">
						<option value="newest" <?php selected( $f_sort, 'newest' ); ?>><?php esc_html_e( 'Newest', 'aifirstsaas-community' ); ?></option>
						<option value="popular" <?php selected( $f_sort, 'popular' ); ?>><?php esc_html_e( 'Most popular', 'aifirstsaas-community' ); ?></option>
					</select>

					<button type="submit" class="aifirst-pulse-filters__submit"><?php esc_html_e( 'Filter', 'aifirstsaas-community' ); ?></button>
				</div>
			</form>

			<p class="aifirst-pulse-result-count">
				<?php
				printf(
					/* translators: %s: number of posts */
					esc_html( _n( '%s post', '%s posts', $total, 'aifirstsaas-community' ) ),
					esc_html( number_format_i18n( $total ) )
				);
				?>
			</p>

			<?php if ( empty( $posts ) ) : ?>
				<div class="aifirst-pulse-no-match">
					<p><?php esc_html_e( 'No posts match these filters.', 'aifirstsaas-community' ); ?></p>
					<a href="<?php echo esc_url( $base_url ); ?>" class="aifirst-pulse-clear-filters">
						<?php esc_html_e( 'Clear filters', 'aifirstsaas-community' ); ?>
					</a>
				</div>
			<?php else : ?>

				<div class="aifirst-social-card-grid">
					<?php
					foreach ( $posts as $post ) :
						$heading_level = 'h3';
						$card_context  = 'pulse';
						include AIFIRST_COMMUNITY_DIR . 'templates/partials/social-card.php';
					endforeach;
					?>
				</div>

				<?php if ( $total_pages > 1 ) : ?>
					<?php
					$filter_params = array();
					if ( $f_platform ) {
						$filter_params['platform'] = $f_platform;
					}
					if ( $f_feature ) {
						$filter_params['feature'] = $f_feature;
					}
					if ( $f_time ) {
						$filter_params['time'] = $f_time;
					}
					if ( $f_sort && 'newest' !== $f_sort ) {
						$filter_params['sort'] = $f_sort;
					}
					?>
					<nav class="aifirst-pulse-pagination" aria-label="<?php esc_attr_e( 'Pagination', 'aifirstsaas-community' ); ?>">
						<?php if ( $paged > 1 ) :
							$prev_num = $paged - 1;
							$prev_url = ( 1 === $prev_num ) ? $base_url : $base_url . 'page/' . $prev_num . '/';
							if ( ! empty( $filter_params ) ) {
								$prev_url = add_query_arg( $filter_params, $prev_url );
							}
						?>
							<a href="<?php echo esc_url( $prev_url ); ?>" class="aifirst-pulse-pagination__prev" aria-label="<?php esc_attr_e( 'Previous page', 'aifirstsaas-community' ); ?>">&larr;</a>
						<?php endif; ?>

						<?php
						$range = 2;
						$start = max( 1, $paged - $range );
						$end   = min( $total_pages, $paged + $range );

						if ( $start > 1 ) :
							$url_1 = $base_url;
							if ( ! empty( $filter_params ) ) {
								$url_1 = add_query_arg( $filter_params, $url_1 );
							}
						?>
							<a href="<?php echo esc_url( $url_1 ); ?>" class="aifirst-pulse-pagination__num">1</a>
							<?php if ( $start > 2 ) : ?>
								<span class="aifirst-pulse-pagination__dots">&hellip;</span>
							<?php endif; ?>
						<?php endif; ?>

						<?php for ( $i = $start; $i <= $end; $i++ ) :
							$page_url = ( 1 === $i ) ? $base_url : $base_url . 'page/' . $i . '/';
							if ( ! empty( $filter_params ) ) {
								$page_url = add_query_arg( $filter_params, $page_url );
							}
							$is_current = ( $i === $paged );
						?>
							<?php if ( $is_current ) : ?>
								<span class="aifirst-pulse-pagination__num aifirst-pulse-pagination__num--current" aria-current="page"><?php echo esc_html( $i ); ?></span>
							<?php else : ?>
								<a href="<?php echo esc_url( $page_url ); ?>" class="aifirst-pulse-pagination__num"><?php echo esc_html( $i ); ?></a>
							<?php endif; ?>
						<?php endfor; ?>

						<?php if ( $end < $total_pages ) : ?>
							<?php if ( $end < $total_pages - 1 ) : ?>
								<span class="aifirst-pulse-pagination__dots">&hellip;</span>
							<?php endif; ?>
							<?php
							$url_last = $base_url . 'page/' . $total_pages . '/';
							if ( ! empty( $filter_params ) ) {
								$url_last = add_query_arg( $filter_params, $url_last );
							}
							?>
							<a href="<?php echo esc_url( $url_last ); ?>" class="aifirst-pulse-pagination__num"><?php echo esc_html( $total_pages ); ?></a>
						<?php endif; ?>

						<?php if ( $paged < $total_pages ) :
							$next_url = $base_url . 'page/' . ( $paged + 1 ) . '/';
							if ( ! empty( $filter_params ) ) {
								$next_url = add_query_arg( $filter_params, $next_url );
							}
						?>
							<a href="<?php echo esc_url( $next_url ); ?>" class="aifirst-pulse-pagination__next" aria-label="<?php esc_attr_e( 'Next page', 'aifirstsaas-community' ); ?>">&rarr;</a>
						<?php endif; ?>
					</nav>
				<?php endif; ?>

			<?php endif; ?>

		<?php endif; ?>

	</div>
</div>
