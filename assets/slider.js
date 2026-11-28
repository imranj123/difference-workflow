// Carousel slider: one slide at a time, swipe or arrows, dots and a "2 / 5" counter.
(() => {
  document.querySelectorAll('[data-slider]').forEach((sl) => {
    const track = sl.querySelector('.slides');
    const slides = [...track.children];
    const count = sl.querySelector('.sl-count'), dots = sl.querySelector('.sl-dots');
    if (slides.length < 2) { sl.classList.add('single'); return; }
    dots.innerHTML = slides.map((_, i) => '<button type="button" aria-label="Go to slide ' + (i + 1) + '"></button>').join('');
    const cur = () => Math.round(track.scrollLeft / track.clientWidth);
    const go = (i) => { i = Math.max(0, Math.min(slides.length - 1, i)); track.scrollTo({ left: i * track.clientWidth, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' }); };
    const sync = () => {
      const i = cur();
      count.textContent = (i + 1) + ' / ' + slides.length;
      [...dots.children].forEach((d, k) => d.setAttribute('aria-current', k === i ? 'true' : 'false'));
      sl.querySelector('.sl-prev').disabled = i === 0; sl.querySelector('.sl-next').disabled = i === slides.length - 1;
      slides.forEach((s, k) => s.querySelectorAll('video').forEach((v) => { if (k !== i) v.pause(); }));
    };
    sl.querySelector('.sl-prev').addEventListener('click', () => go(cur() - 1));
    sl.querySelector('.sl-next').addEventListener('click', () => go(cur() + 1));
    [...dots.children].forEach((d, k) => d.addEventListener('click', () => go(k)));
    sl.tabIndex = 0;
    sl.addEventListener('keydown', (e) => { if (e.key === 'ArrowLeft') { e.preventDefault(); go(cur() - 1); } if (e.key === 'ArrowRight') { e.preventDefault(); go(cur() + 1); } });
    let t; track.addEventListener('scroll', () => { clearTimeout(t); t = setTimeout(sync, 60); });
    window.addEventListener('resize', () => go(cur()));
    sync();
  });
})();
