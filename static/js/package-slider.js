document.addEventListener('DOMContentLoaded', () => {
  const track = document.querySelector('[data-package-track]');
  if (!track) {
    return;
  }

  const section = track.closest('section');
  const nav = section ? section.querySelector('[data-package-nav]') : null;
  const prevBtn = nav ? nav.querySelector('[data-package-prev]') : null;
  const nextBtn = nav ? nav.querySelector('[data-package-next]') : null;

  function getStep() {
    const card = track.querySelector('.mm-package-card');
    const gap = parseFloat(getComputedStyle(track).columnGap) || 0;
    return card ? card.offsetWidth + gap : track.clientWidth;
  }

  function update() {
    const overflow = track.scrollWidth > track.clientWidth + 1;

    if (nav) {
      nav.classList.toggle('d-none', !overflow);
      nav.classList.toggle('d-flex', overflow);
    }

    track.classList.toggle('is-centered', !overflow);

    if (prevBtn) {
      prevBtn.disabled = track.scrollLeft <= 0;
    }
    if (nextBtn) {
      nextBtn.disabled = track.scrollLeft + track.clientWidth >= track.scrollWidth - 1;
    }
  }

  if (prevBtn) {
    prevBtn.addEventListener('click', () => {
      track.scrollBy({ left: -getStep(), behavior: 'smooth' });
    });
  }

  if (nextBtn) {
    nextBtn.addEventListener('click', () => {
      track.scrollBy({ left: getStep(), behavior: 'smooth' });
    });
  }

  track.addEventListener('scroll', update, { passive: true });
  window.addEventListener('resize', update);
  window.addEventListener('load', update);

  if ('ResizeObserver' in window) {
    new ResizeObserver(update).observe(track);
  }

  update();
});
