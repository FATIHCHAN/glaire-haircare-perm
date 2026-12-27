(() => {
  const pages = new Set([
    '/', '/glaire/', '/strizhki-volos-perm/', '/okrashivaniya-perm/',
    '/esteticheskaya-trihologiya-perm/', '/rekonstruktsii-i-uhody-perm/',
    '/modifikatsii-volos-perm/', '/halloween/', '/halloween-bonus/', '/halloween-surprise/'
  ]);
  const path = location.pathname === '/' ? '/' : location.pathname.replace(/\/?$/, '/');
  if (location.hostname !== 'glaire.ru' || !pages.has(path)) return;
  function count(metric) {
    fetch('/analytics/collect.php', {
      method: 'POST', credentials: 'omit', referrerPolicy: 'no-referrer',
      keepalive: true, headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ metric, path })
    }).catch(() => {});
  }
  count('pageview');
  document.addEventListener('click', event => {
    const link = event.target.closest?.('a[href]');
    if (!link) return;
    try {
      const url = new URL(link.href, location.href);
      if (url.hostname === 'dikidi.net' && url.hash.startsWith('#widget=')) count('booking');
    } catch {}
  }, true);
})();
