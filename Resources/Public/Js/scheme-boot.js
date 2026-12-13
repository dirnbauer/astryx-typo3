// Match the switch in astryx.js before the first paint.
(() => {
  let scheme = document.currentScript.dataset.scheme;
  try {
    const saved = localStorage.getItem('g-scheme');
    if (['light', 'dark', 'system'].includes(saved)) scheme = saved;
  } catch {
    // When storage is unavailable, the configured site preference still works.
  }
  if (scheme === 'light' || scheme === 'dark') document.documentElement.classList.add(scheme);
})();
