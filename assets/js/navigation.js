(function () {
  if (!window.fetch || !window.history.pushState || !window.DOMParser) {
    return;
  }

  const scrollKey = 'vacanseeScroll';
  let request;
  let navigation = 0;

  function isInternal(url) {
    return url.origin === location.origin && /^https?:$/.test(url.protocol);
  }

  function saveScroll() {
    history.replaceState({
      ...(history.state || {}),
      [scrollKey]: { x: scrollX, y: scrollY }
    }, '', location.href);
  }

  function render(html) {
    const next = new DOMParser().parseFromString(html, 'text/html');
    if (!next.body || !next.title) {
      throw new Error('The server response did not contain a complete page.');
    }

    const scripts = [...next.body.querySelectorAll('script')];
    scripts.forEach(script => script.remove());

    document.head.querySelectorAll('style').forEach(style => style.remove());
    next.head.querySelectorAll('style').forEach(style => {
      document.head.appendChild(document.importNode(style, true));
    });
    document.title = next.title;
    document.body.replaceWith(document.importNode(next.body, true));

    for (const script of scripts) {
      const type = (script.getAttribute('type') || '').toLowerCase();
      if (!script.hasAttribute('src') &&
        (!type || type === 'text/javascript' || type === 'application/javascript')) {
        new Function(script.textContent).call(window);
      }
    }
  }

  async function visit(url, { method = 'GET', body = null, push = true, scroll, fallback } = {}) {
    const target = new URL(url, location.href);
    if (!isInternal(target)) {
      location.assign(target.href);
      return;
    }

    if (push) {
      saveScroll();
      history.pushState({ [scrollKey]: { x: 0, y: 0 } }, '', target.href);
    }
    request?.abort();
    const controller = new AbortController();
    request = controller;
    const id = ++navigation;
    let responseReceived = false;
    let destination = target.href;

    try {
      const response = await fetch(target.href, {
        method,
        body,
        credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        signal: controller.signal
      });
      responseReceived = true;
      destination = response.url || target.href;

      if (!isInternal(new URL(destination)) ||
        !(response.headers.get('content-type') || '').includes('text/html')) {
        location.assign(destination);
        return;
      }

      render(await response.text());
      if (id !== navigation) return;

      if (push && destination !== location.href) {
        history.replaceState({ [scrollKey]: { x: 0, y: 0 } }, '', destination);
      }
      window.scrollTo(scroll?.x || 0, scroll?.y || 0);
    } catch (error) {
      if (error.name === 'AbortError') return;
      console.error('In-page navigation failed; loading the destination normally.', error);
      if (!responseReceived && fallback) fallback();
      else location.assign(destination);
    } finally {
      if (request === controller) request = null;
    }
  }

  document.addEventListener('click', event => {
    if (event.defaultPrevented || event.button !== 0 ||
      event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

    const link = event.target.closest('a[href]');
    if (!link || link.hasAttribute('download') ||
      (link.target && link.target !== '_self')) return;

    const url = new URL(link.href, location.href);
    if (!isInternal(url) || url.href === location.href ||
      (url.pathname === location.pathname && url.search === location.search && url.hash)) return;

    event.preventDefault();
    visit(url.href);
  });

  document.addEventListener('submit', event => {
    const form = event.target;
    const method = form.method.toUpperCase();
    if (event.defaultPrevented || !['GET', 'POST'].includes(method) ||
      (form.target && form.target !== '_self') ||
      form.dataset.nativeNavigation !== undefined ||
      (method === 'GET' && form.querySelector('input[type="file"]'))) return;

    // read the attribute: an input named "action" hides the form.action property
    const action = form.getAttribute('action');
    const url = new URL(action || location.href, action ? document.baseURI : location.href);
    if (!isInternal(url)) return;

    const data = new FormData(form);
    if (event.submitter?.name) data.append(event.submitter.name, event.submitter.value);
    event.preventDefault();

    if (method === 'GET') {
      const names = new Set(data.keys());
      names.forEach(name => url.searchParams.delete(name));
      data.forEach((value, name) => url.searchParams.append(name, value));
      visit(url.href);
      return;
    }

    visit(url.href, {
      method,
      body: data,
      fallback: () => {
        if (!form.isConnected) return;
        form.dataset.nativeNavigation = '';
        if (event.submitter) form.requestSubmit(event.submitter);
        else form.requestSubmit();
      }
    });
  });

  window.addEventListener('popstate', event => {
    visit(location.href, { push: false, scroll: event.state?.[scrollKey] });
  });

  window.vacanseeNavigate = url => visit(new URL(url, document.baseURI).href);
})();