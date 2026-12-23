<?php
/**
 * Social feed slider: shortcode [aifirst_social_slider] and
 * PHP function aifirst_community_render_slider().
 *
 * Vanilla JS + CSS scroll-snap. No autoplay.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AIFirst_Community_Slider {

	private static int $instance_id = 0;

	public function __construct() {
		add_shortcode( 'aifirst_social_slider', array( $this, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue' ) );
	}

	public function shortcode( $atts ): string {
		$atts = shortcode_atts( self::defaults(), $atts, 'aifirst_social_slider' );
		return self::render( $atts );
	}

	public static function defaults(): array {
		return array(
			'orientation'   => 'horizontal',
			'count'         => 8,
			'platform'      => '',
			'feature'       => '',
			'tool'          => '',
			'time'          => '30d',
			'title'         => '',
			'heading_level' => 'h3',
			'more_link'     => 'on',
			'card_context'  => '',
		);
	}

	/**
	 * Render the slider. Called by shortcode and by the global function.
	 */
	public static function render( array $args ): string {
		$args = wp_parse_args( $args, self::defaults() );

		$orientation   = in_array( $args['orientation'], array( 'horizontal', 'vertical' ), true ) ? $args['orientation'] : 'horizontal';
		$count         = min( max( 1, (int) $args['count'] ), 20 );
		$heading_level = in_array( $args['heading_level'], array( 'h2', 'h3', 'h4', 'h5', 'h6' ), true ) ? $args['heading_level'] : 'h3';

		$posts = AIFirst_Community_Feed_Query::get_slider( array(
			'count'    => $count,
			'platform' => sanitize_key( $args['platform'] ),
			'feature'  => sanitize_key( $args['feature'] ),
			'tool'     => sanitize_key( $args['tool'] ),
			'time'     => sanitize_key( $args['time'] ),
		) );

		if ( empty( $posts ) ) {
			return '';
		}

		self::$instance_id++;
		$id = 'aifirst-slider-' . self::$instance_id;

		$more_link_html = '';
		if ( 'on' === $args['more_link'] || '1' === $args['more_link'] || true === $args['more_link'] ) {
			$more_url = home_url( '/pulse/' );
			$params   = array();
			if ( $args['platform'] ) {
				$params['platform'] = $args['platform'];
			}
			if ( $args['feature'] ) {
				$params['feature'] = $args['feature'];
			}
			if ( ! empty( $params ) ) {
				$more_url = add_query_arg( $params, $more_url );
			}

			$more_link_html = sprintf(
				'<a class="aifirst-slider__more" href="%s">%s</a>',
				esc_url( $more_url ),
				esc_html__( 'See all in AI Pulse', 'aifirstsaas-community' )
			);
		}

		ob_start();
		?>
		<div class="aifirst-slider aifirst-slider--<?php echo esc_attr( $orientation ); ?>" id="<?php echo esc_attr( $id ); ?>" data-orientation="<?php echo esc_attr( $orientation ); ?>">
			<?php if ( $args['title'] ) : ?>
				<div class="aifirst-slider__header">
					<<?php echo $heading_level; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> class="aifirst-slider__title"><?php echo esc_html( $args['title'] ); ?></<?php echo $heading_level; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
					<?php echo $more_link_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			<?php elseif ( $more_link_html ) : ?>
				<div class="aifirst-slider__header aifirst-slider__header--link-only">
					<?php echo $more_link_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			<?php endif; ?>

			<div class="aifirst-slider__viewport" role="region" aria-label="<?php esc_attr_e( 'Social posts', 'aifirstsaas-community' ); ?>" tabindex="0">
				<div class="aifirst-slider__track">
					<?php
					$card_heading = ( 'h2' === $heading_level ) ? 'h3' : 'h4';
					foreach ( $posts as $post ) :
						$card_context = $args['card_context'] ?: 'slider';
						?>
						<div class="aifirst-slider__slide">
							<?php include AIFIRST_COMMUNITY_DIR . 'templates/partials/social-card.php'; ?>
						</div>
					<?php endforeach; ?>
				</div>
			</div>

			<div class="aifirst-slider__controls">
				<button type="button" class="aifirst-slider__btn aifirst-slider__btn--prev" aria-label="<?php esc_attr_e( 'Previous', 'aifirstsaas-community' ); ?>" disabled>
					<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg>
				</button>
				<button type="button" class="aifirst-slider__btn aifirst-slider__btn--next" aria-label="<?php esc_attr_e( 'Next', 'aifirstsaas-community' ); ?>">
					<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"></polyline></svg>
				</button>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	public function maybe_enqueue(): void {
		global $post;

		$should_enqueue = false;

		if ( $post && has_shortcode( $post->post_content ?? '', 'aifirst_social_slider' ) ) {
			$should_enqueue = true;
		}

		if ( get_query_var( 'aifirst_community_page' ) ) {
			$should_enqueue = true;
		}

		if ( is_singular( 'aifirst_tool' ) ) {
			$feed_settings = get_option( 'aifirst_community_feed_settings', array() );
			if ( $feed_settings['show_tool_slider'] ?? true ) {
				$should_enqueue = true;
			}
		}

		if ( $should_enqueue ) {
			wp_enqueue_style(
				'aifirst-community-public',
				AIFIRST_COMMUNITY_URL . 'assets/css/public.css',
				array(),
				AIFIRST_COMMUNITY_VERSION
			);

			wp_enqueue_script(
				'aifirst-community-slider',
				AIFIRST_COMMUNITY_URL . 'assets/js/slider.js',
				array(),
				AIFIRST_COMMUNITY_VERSION,
				true
			);
		}
	}
}

/**
 * Global function to render the slider from a theme template.
 */
function aifirst_community_render_slider( array $args = array() ): string {
	return AIFirst_Community_Slider::render( $args );
}
