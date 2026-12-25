export function connectDirections(root, renderer) {
    const find = (hook) => root.querySelector(`[data-route-${hook}]`);
    const panel = find('panel');
    if (!panel) return null;
    const open = find('open');
    const close = find('close');
    const form = find('form');
    const gps = find('gps');
    const pick = find('pick');
    const submit = find('submit');
    const status = find('status');
    const result = find('result');
    const canvas = root.querySelector('[data-gis-map]');
    let site;
    let start;
    let request;
    let locationAttempt = 0;
    let picking = false;
    const initialTabIndex = canvas.getAttribute('tabindex');

    function setPicking(active) {
        picking = active;
        root.toggleAttribute('data-route-picking', active);
        pick.setAttribute('aria-pressed', String(active));
        if (active) canvas.tabIndex = 0;
        else if (initialTabIndex === null) canvas.removeAttribute('tabindex');
        else canvas.setAttribute('tabindex', initialTabIndex);
    }

    function clearResult() {
        request?.abort();
        request = null;
        submit.disabled = !start || picking;
        result.hidden = true;
        renderer.clear();
    }

    function setStart(point, label) {
        start = point;
        renderer.start?.(point);
        clearResult();
        find('start').textContent = label;
        status.textContent = '';
    }

    function closePanel(restoreFocus = false) {
        locationAttempt++;
        gps.disabled = false;
        setPicking(false);
        panel.hidden = true;
        open.setAttribute('aria-expanded', 'false');
        setStart(null, 'No starting point selected');
        if (restoreFocus) open.focus();
    }

    function selectSite(next) {
        closePanel();
        site = next;
        open.hidden = !site?.id;
        if (site) find('destination').textContent = `${site.name} · ${site.location}`;
    }

    open.addEventListener('click', () => {
        if (!site?.id) return;
        panel.hidden = false;
        const body = panel.querySelector?.('.map-directions-body');
        if (body) body.scrollTop = 0;
        open.setAttribute('aria-expanded', 'true');
        close.focus();
    });
    close.addEventListener('click', () => closePanel(true));
    find('clear').addEventListener('click', () => {
        clearResult();
        status.textContent = 'Route cleared.';
        submit.focus();
    });
    pick.addEventListener('click', () => {
        locationAttempt++;
        gps.disabled = false;
        setPicking(!picking);
        // An old route could move the map while the visitor picks a new start.
        if (picking) clearResult();
        submit.disabled = !start || picking;
        status.textContent = picking ? 'Choose a point on the map, or press Enter to use the map center.' : '';
        if (picking) {
            canvas.focus({ preventScroll: true });
            if (root.matches?.('[data-gis-workspace]')) canvas.scrollIntoView({ block: 'center' });
        }
    });
    gps.addEventListener('click', () => {
        setPicking(false);
        submit.disabled = !start || Boolean(request);
        if (globalThis.isSecureContext === false || !navigator.geolocation) {
            status.textContent = 'Location is unavailable. Pick a starting point on the map.';
            return;
        }
        const attempt = ++locationAttempt;
        gps.disabled = true;
        status.textContent = 'Finding your location…';
        navigator.geolocation.getCurrentPosition(({ coords }) => {
            if (attempt !== locationAttempt) return;
            gps.disabled = false;
            setStart({ longitude: coords.longitude, latitude: coords.latitude }, 'My location');
        }, (error) => {
            if (attempt !== locationAttempt) return;
            gps.disabled = false;
            status.textContent = error.code === 1
                ? 'Location permission was denied. Pick a starting point on the map.'
                : 'Your location could not be found. Try again or pick a starting point on the map.';
        }, { timeout: 8000, maximumAge: 0 });
    });
    form.addEventListener('change', () => {
        clearResult();
        status.textContent = '';
    });
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!site || !start || picking) {
            status.textContent = 'Choose a starting point first.';
            return;
        }
        clearResult();
        if (!navigator.onLine) {
            status.textContent = 'You’re offline. Reconnect and try again.';
            return;
        }
        const fields = new FormData(form);
        const current = new AbortController();
        request = current;
        submit.disabled = true;
        status.textContent = 'Finding a route…';
        try {
            const url = panel.dataset.routeUrl.replace('__site__', site.id);
            const response = await fetch(url, {
                method: 'POST', credentials: 'same-origin', cache: 'no-store', signal: current.signal,
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': fields.get('_token') },
                body: JSON.stringify({ ...start, mode: fields.get('mode') }),
            });
            const route = await response.json();
            if (request !== current) return;
            if (!response.ok) {
                if (route.code === 'no_route') status.textContent = 'We couldn’t find a reliable route to this site. Try another starting point or travel mode, or ask the association for local directions.';
                else if ([403, 404].includes(response.status)) status.textContent = 'This site is no longer available. Refresh the map.';
                else if (response.status === 422) status.textContent = 'That starting point is invalid. Choose another point.';
                else if (response.status === 429) status.textContent = 'Too many route requests. Wait a moment and try again.';
                else throw new Error('Directions unavailable');
                return;
            }
            result.hidden = false;
            const partial = find('partial');
            if (partial) {
                partial.hidden = !route.partial;
                find('partial-note').textContent = route.partial
                    ? `Directions end near ${route.partial.name}. Public access and onward travel to the project site are unverified. Confirm with the association.`
                    : '';
            }
            renderer.show(route.geometry, routePadding(root, panel), route.partial);
            find('duration').textContent = `${Math.max(1, Math.round(route.duration / 60))} min estimated`;
            find('distance').textContent = formatDistance(route.distance);
            find('steps').replaceChildren(...route.steps.map(({ instruction, distance }) => {
                const step = document.createElement('li');
                step.textContent = distance > 0 ? `${instruction} · ${formatDistance(distance)}` : instruction;
                return step;
            }));
            status.textContent = route.partial ? 'Partial route shown on the map.' : 'Route shown on the map.';
            if (root.matches?.('[data-gis-workspace]')) {
                canvas.scrollIntoView({ block: 'center' });
            } else {
                status.scrollIntoView?.({ block: 'start' });
            }
        } catch {
            if (request === current) {
                renderer.clear();
                result.hidden = true;
                status.textContent = 'Directions are temporarily unavailable. Try again.';
            }
        } finally {
            if (request === current && result.hidden) status.scrollIntoView?.({ block: 'nearest' });
            if (request === current) {
                request = null;
                submit.disabled = !start || picking;
            }
        }
    });

    return {
        selectSite,
        get isOpen() { return !panel.hidden; },
        close: closePanel,
        pickPoint(longitude, latitude) {
            if (!picking) return false;
            setPicking(false);
            setStart({ longitude, latitude }, 'Point selected on map');
            submit.focus();
            return true;
        },
    };
}

function formatDistance(meters) {
    return meters < 1000 ? `${Math.round(meters)} m` : `${(meters / 1000).toFixed(1)} km`;
}

function routePadding(root, panel) {
    if (root.matches?.('[data-gis-workspace]')) return { left: 48, right: 48, top: 52, bottom: 56 };
    const map = root.getBoundingClientRect();
    const route = panel.getBoundingClientRect();
    const explorer = root.querySelector('.map-app-explorer').getBoundingClientRect();
    const toolbar = root.querySelector('.map-app-toolbar').getBoundingClientRect();
    const gap = 16;
    if (route.width > map.width / 2) {
        return { left: gap, right: gap, top: Math.min(map.height / 4, toolbar.bottom - map.top + 60),
            bottom: Math.min(map.height / 2, map.bottom - route.top + gap) };
    }
    return { top: 90, bottom: 36, left: Math.min(map.width / 3, explorer.right - map.left + gap),
        right: Math.min(map.width / 3, map.right - route.left + gap) };
}
