/**
 * AI First SaaS Community — Slider (vanilla JS + scroll-snap).
 *
 * No autoplay. Keyboard arrows and touch swipe. No layout shift.
 */
(function () {
	'use strict';

	function initSlider(el) {
		var viewport = el.querySelector('.aifirst-slider__viewport');
		var track = el.querySelector('.aifirst-slider__track');
		var prev = el.querySelector('.aifirst-slider__btn--prev');
		var next = el.querySelector('.aifirst-slider__btn--next');
		var orientation = el.dataset.orientation || 'horizontal';
		var isVertical = orientation === 'vertical';

		if (!viewport || !track || !prev || !next) return;

		function getScrollProp() {
			return isVertical ? 'scrollTop' : 'scrollLeft';
		}

		function getOffsetProp() {
			return isVertical ? 'offsetHeight' : 'offsetWidth';
		}

		function getScrollSize() {
			return isVertical ? track.scrollHeight : track.scrollWidth;
		}

		function updateButtons() {
			var scrollPos = viewport[getScrollProp()];
			var viewportSize = viewport[getOffsetProp()];
			var maxScroll = getScrollSize() - viewportSize;

			prev.disabled = scrollPos <= 1;
			next.disabled = scrollPos >= maxScroll - 1;
		}

		function scrollBy(direction) {
			var slides = track.querySelectorAll('.aifirst-slider__slide');
			if (!slides.length) return;

			var slideSize = slides[0][getOffsetProp()];
			var gap = parseInt(getComputedStyle(track).gap, 10) || 24;
			var amount = (slideSize + gap) * direction;

			viewport.scrollBy({
				[isVertical ? 'top' : 'left']: amount,
				behavior: 'smooth'
			});
		}

		prev.addEventListener('click', function () { scrollBy(-1); });
		next.addEventListener('click', function () { scrollBy(1); });

		viewport.addEventListener('scroll', updateButtons, { passive: true });

		viewport.addEventListener('keydown', function (e) {
			var back = isVertical ? 'ArrowUp' : 'ArrowLeft';
			var fwd = isVertical ? 'ArrowDown' : 'ArrowRight';

			if (e.key === back) {
				e.preventDefault();
				scrollBy(-1);
			} else if (e.key === fwd) {
				e.preventDefault();
				scrollBy(1);
			}
		});

		updateButtons();

		if (typeof ResizeObserver !== 'undefined') {
			new ResizeObserver(updateButtons).observe(viewport);
		}
	}

	function init() {
		var sliders = document.querySelectorAll('.aifirst-slider');
		for (var i = 0; i < sliders.length; i++) {
			initSlider(sliders[i]);
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
