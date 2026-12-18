<?php
/**
 * Template: /resources/community/ landing page.
 *
 * Shows all tools with community links, paginated 20/page,
 * sorted by last-reviewed descending.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$per_page = 20;
$paged    = max( 1, (int) get_query_var( 'paged', 1 ) );
$offset   = ( $paged - 1 ) * $per_page;

$tools       = AIFirst_Community_Core_Bridge::get_tools_with_community_links( $per_page, $offset );
$total_tools = AIFirst_Community_Core_Bridge::count_tools_with_community_links();
$total_pages = (int) ceil( $total_tools / $per_page );
$platforms   = AIFirst_Community_Platforms::get_all();

wp_enqueue_style(
	'aifirst-community-public',
	AIFIRST_COMMUNITY_URL . 'assets/css/public.css',
	array(),
	AIFIRST_COMMUNITY_VERSION
);

get_header();
?>

<div class="aifirst-community-landing">
	<div class="aifirst-community-landing__inner">

		<nav class="aifirst-community-breadcrumbs" aria-label="<?php esc_attr_e( 'Breadcrumb', 'aifirstsaas-community' ); ?>">
			<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Home', 'aifirstsaas-community' ); ?></a>
			<span class="aifirst-community-breadcrumbs__sep" aria-hidden="true">/</span>
			<a href="<?php echo esc_url( home_url( '/resources/' ) ); ?>"><?php esc_html_e( 'Resources', 'aifirstsaas-community' ); ?></a>
			<span class="aifirst-community-breadcrumbs__sep" aria-hidden="true">/</span>
			<span aria-current="page"><?php esc_html_e( 'Community', 'aifirstsaas-community' ); ?></span>
		</nav>

		<header class="aifirst-community-landing__header">
			<h1><?php esc_html_e( 'Community Discussion Links', 'aifirstsaas-community' ); ?></h1>
			<p class="aifirst-community-landing__intro">
				<?php esc_html_e( 'Find where people are talking about AI SaaS tools — Reddit threads, GitHub repos, Discord servers, and more. All links are manually curated.', 'aifirstsaas-community' ); ?>
			</p>
		</header>

		<?php if ( empty( $tools ) ) : ?>
			<p class="aifirst-community-landing__empty">
				<?php esc_html_e( 'No community links have been added yet. Check back soon!', 'aifirstsaas-community' ); ?>
			</p>
		<?php else : ?>

			<div class="aifirst-community-tool-grid">
				<?php foreach ( $tools as $tool ) : ?>
					<?php
					$tool_id  = (int) $tool['tool_id'];
					$post_id  = (int) $tool['post_id'];
					$title    = $tool['title'] ?? '';
					$logo_url = $tool['logo_url'] ?? '';
					$count    = (int) $tool['link_count'];

					$links = AIFirst_Community_Query::get_links_for_tool( $tool_id, true );
					$permalink = get_permalink( $post_id );
					?>
					<article class="aifirst-community-tool-card">
						<div class="aifirst-community-tool-card__header">
							<?php if ( $logo_url ) : ?>
								<img class="aifirst-community-tool-card__logo"
									 src="<?php echo esc_url( $logo_url ); ?>"
									 alt=""
									 width="32"
									 height="32"
									 loading="lazy" />
							<?php endif; ?>
							<h2 class="aifirst-community-tool-card__title">
								<?php if ( $permalink ) : ?>
									<a href="<?php echo esc_url( $permalink ); ?>">
										<?php echo esc_html( $title ); ?>
									</a>
								<?php else : ?>
									<?php echo esc_html( $title ); ?>
								<?php endif; ?>
							</h2>
						</div>

						<?php if ( ! empty( $links ) ) : ?>
							<ul class="aifirst-community-tool-card__links">
								<?php foreach ( $links as $link ) : ?>
									<?php
									$platform = AIFirst_Community_Platforms::get( $link['platform'] );
									$icon_svg = $platform ? AIFirst_Community_Platforms::get_icon_svg_safe( $link['platform'] ) : '';
									$label    = $link['label'] ?: ( $platform['default_label'] ?? $link['platform'] );
									?>
									<li>
										<a href="<?php echo esc_url( $link['url'] ); ?>"
										   rel="nofollow noopener external"
										   target="_blank">
											<?php if ( $icon_svg ) : ?>
												<span class="platform-icon" aria-hidden="true">
													<?php echo $icon_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sanitized in get_icon_svg_safe() ?>
												</span>
											<?php endif; ?>
											<span class="platform-label"><?php echo esc_html( $label ); ?></span>
										</a>
									</li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
					</article>
				<?php endforeach; ?>
			</div>

			<?php if ( $total_pages > 1 ) : ?>
				<nav class="aifirst-community-pagination" aria-label="<?php esc_attr_e( 'Pagination', 'aifirstsaas-community' ); ?>">
					<?php
					$base_url = home_url( '/resources/community/' );

					if ( $paged > 1 ) :
						$prev_url = ( 2 === $paged ) ? $base_url : $base_url . 'page/' . ( $paged - 1 ) . '/';
						?>
						<a href="<?php echo esc_url( $prev_url ); ?>" class="aifirst-community-pagination__prev">
							&larr; <?php esc_html_e( 'Previous', 'aifirstsaas-community' ); ?>
						</a>
					<?php endif; ?>

					<span class="aifirst-community-pagination__info">
						<?php
						printf(
							/* translators: 1: current page, 2: total pages */
							esc_html__( 'Page %1$d of %2$d', 'aifirstsaas-community' ),
							$paged,
							$total_pages
						);
						?>
					</span>

					<?php if ( $paged < $total_pages ) : ?>
						<a href="<?php echo esc_url( $base_url . 'page/' . ( $paged + 1 ) . '/' ); ?>" class="aifirst-community-pagination__next">
							<?php esc_html_e( 'Next', 'aifirstsaas-community' ); ?> &rarr;
						</a>
					<?php endif; ?>
				</nav>
			<?php endif; ?>

		<?php endif; ?>

	</div>
</div>

<?php
get_footer();
