// Live refresh: [data-live] holds the interval in seconds; its [data-live-region] is reloaded from the
// same URL while the page is visible and not paused. [data-live-toggle] pauses and resumes it, and
// [data-live-ago] tells how long ago the region was refreshed. Without JavaScript the page is static.
const live = document.querySelector('[data-live]');
if (live) {
  const region = live.querySelector('[data-live-region]');
  const toggle = live.querySelector('[data-live-toggle]');
  const ago = live.querySelector('[data-live-ago]');
  const dot = live.querySelector('[data-live-dot]');
  const every = Math.max(5, Number(live.dataset.live) || 10) * 1000;
  let paused = false;
  let refreshedAt = Date.now();
  let busy = false;

  const label = (state) => {
    if (!toggle) return;
    toggle.textContent = state ? toggle.dataset.resume : toggle.dataset.pause;
    toggle.setAttribute('aria-pressed', String(state));
    dot?.classList.toggle('pulse', !state);
  };

  const refresh = async () => {
    if (paused || busy || document.hidden || !region) return;
    busy = true;
    try {
      const response = await fetch(window.location.href, { headers: { 'X-Requested-With': 'fetch' }, credentials: 'same-origin' });
      if (response.ok) {
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        const fresh = page.querySelector('[data-live-region]');
        if (fresh) {
          region.replaceChildren(...fresh.childNodes);
          refreshedAt = Date.now();
        }
      }
    } catch {
      // A failed refresh keeps the current rows; the next one tries again.
    } finally {
      busy = false;
    }
  };

  toggle?.addEventListener('click', () => {
    paused = !paused;
    label(paused);
    if (!paused) refresh();
  });

  setInterval(refresh, every);
  setInterval(() => {
    if (ago) ago.textContent = String(Math.round((Date.now() - refreshedAt) / 1000));
  }, 1000);
  label(false);
}
