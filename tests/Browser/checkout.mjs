// Uses Chrome DevTools and Node's built-in WebSocket; no test package is required.
// Run against the dedicated tests/Support/Checkout server, never a real application database.
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { mkdtemp, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const base = 'http://127.0.0.1:18080';
const profile = await mkdtemp(join(tmpdir(), 'activefit-checkout-chrome-'));
const chrome = spawn(
    process.env.CHROME_BIN ?? '/usr/bin/google-chrome',
    [
        '--headless',
        '--no-sandbox',
        '--disable-gpu',
        '--disable-dev-shm-usage',
        '--remote-debugging-port=19222',
        `--user-data-dir=${profile}`,
        'about:blank',
    ],
    { stdio: 'ignore' },
);
const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
let ws;
try {
    let tabs;
    for (let attempt = 0; attempt < 80; attempt++) {
        try {
            tabs = await (await fetch('http://127.0.0.1:19222/json')).json();
            break;
        } catch {
            await sleep(100);
        }
    }
    assert(tabs?.length, 'Chrome did not start');
    ws = new WebSocket(
        tabs.find((tab) => tab.type === 'page').webSocketDebuggerUrl,
    );
    await new Promise((resolve, reject) => {
        ws.onopen = resolve;
        ws.onerror = reject;
    });
    let id = 0;
    const waiting = new Map();
    const errors = [];
    const redirects = [];
    const call = (method, params = {}) =>
        new Promise((resolve, reject) => {
            const next = ++id;
            waiting.set(next, { resolve, reject });
            ws.send(JSON.stringify({ id: next, method, params }));
        });
    ws.onmessage = async ({ data }) => {
        const message = JSON.parse(data);
        if (message.id) {
            const pending = waiting.get(message.id);
            waiting.delete(message.id);
            if (message.error)
                pending?.reject(new Error(JSON.stringify(message.error)));
            else pending?.resolve(message.result);
        }
        if (message.method === 'Runtime.exceptionThrown')
            errors.push(message.params.exceptionDetails.text);
        if (message.method === 'Fetch.requestPaused') {
            const { requestId, request } = message.params;
            if (request.url.startsWith('https://secure.snd.payu.com/')) {
                redirects.push(request.url);
                await call('Fetch.fulfillRequest', {
                    requestId,
                    responseCode: 200,
                    responseHeaders: [
                        { name: 'Content-Type', value: 'text/html' },
                    ],
                    body: Buffer.from('<h1>Mock PayU</h1>').toString('base64'),
                });
            } else if (
                request.url.startsWith(base) ||
                request.url.startsWith('data:')
            ) {
                await call('Fetch.continueRequest', { requestId });
            } else {
                await call('Fetch.failRequest', {
                    requestId,
                    errorReason: 'BlockedByClient',
                });
            }
        }
    };
    await call('Page.enable');
    await call('Runtime.enable');
    await call('Fetch.enable', { patterns: [{ urlPattern: '*' }] });
    const evaluate = async (expression) => {
        const result = await call('Runtime.evaluate', {
            expression,
            awaitPromise: true,
            returnByValue: true,
        });
        if (result.exceptionDetails)
            throw new Error(JSON.stringify(result.exceptionDetails));
        return result.result.value;
    };
    const until = async (expression) => {
        for (let attempt = 0; attempt < 120; attempt++) {
            try {
                if (await evaluate(expression)) return;
            } catch {
                /* Navigation replaces the execution context. */
            }
            await sleep(100);
        }
        throw new Error(`Timed out: ${expression}`);
    };
    const navigate = async (path) => {
        await call('Page.navigate', { url: base + path });
    };
    const fill = async (prefix, first, email) =>
        evaluate(`(() => {
        const values = { '${prefix}-first-name': ${JSON.stringify(first)}, '${prefix}-last-name': 'Testowy', '${prefix}-email': ${JSON.stringify(email)}, '${prefix}-phone': '600 111 222' };
        for (const [id, value] of Object.entries(values)) {
            const input = document.getElementById(id); input.value = value; input.dispatchEvent(new Event('input', { bubbles: true }));
        }
    })()`);
    const state = async () =>
        (await fetch(`${base}/__checkout_test/state`)).json();
    await navigate('/galeria');
    await until(`!!document.getElementById('gallery-categories')`);
    assert.equal(
        await evaluate(
            `document.querySelectorAll('#gallery-categories a').length`,
        ),
        5,
        'Gallery starts with four categories plus all photos',
    );
    await evaluate(
        `document.querySelector('button[aria-controls="gallery-categories"]').click()`,
    );
    await until(
        `document.querySelectorAll('#gallery-categories a').length === 7`,
    );
    assert.equal(
        await evaluate(
            `document.querySelector('button[aria-controls="gallery-categories"]').getAttribute('aria-expanded')`,
        ),
        'true',
    );
    await evaluate(
        `document.querySelector('button[aria-controls="gallery-categories"]').click()`,
    );
    await until(
        `document.querySelectorAll('#gallery-categories a').length === 5`,
    );
    for (const [width, columns] of [
        [1440, 6],
        [768, 4],
        [390, 2],
        [320, 2],
    ]) {
        await call('Emulation.setDeviceMetricsOverride', {
            width,
            height: 900,
            deviceScaleFactor: 1,
            mobile: width < 768,
        });
        assert.equal(
            await evaluate(`(() => {
            const photos = Array.from(document.querySelectorAll('[aria-label="Zdjęcia galerii"] > button'));
            const top = photos[0].getBoundingClientRect().top;
            return photos.filter(photo => Math.abs(photo.getBoundingClientRect().top - top) < 1).length === ${columns}
                && document.documentElement.scrollWidth <= innerWidth;
        })()`),
            true,
            `Gallery fits ${columns} thumbnails per row at ${width}px`,
        );
    }
    await evaluate(
        `document.querySelector('[aria-label="Zdjęcia galerii"] > button').click()`,
    );
    await until(`!!document.querySelector('[role="dialog"] img')`);
    const firstGalleryAlt = await evaluate(
        `document.querySelector('[role="dialog"] img').alt`,
    );
    await evaluate(
        `Array.from(document.querySelectorAll('[role="dialog"] button')).find(button => button.textContent.includes('Następne zdjęcie')).click()`,
    );
    await until(
        `document.querySelector('[role="dialog"] img').alt !== ${JSON.stringify(firstGalleryAlt)}`,
    );
    await call('Input.dispatchKeyEvent', {
        type: 'keyDown',
        key: 'Escape',
        code: 'Escape',
    });
    await call('Input.dispatchKeyEvent', {
        type: 'keyUp',
        key: 'Escape',
        code: 'Escape',
    });
    await until(`!document.querySelector('[role="dialog"]')`);
    await evaluate(
        `document.querySelector('button[aria-controls="gallery-categories"]').click()`,
    );
    await until(
        `document.querySelectorAll('#gallery-categories a').length === 7`,
    );
    await evaluate(
        `Array.from(document.querySelectorAll('#gallery-categories a')).find(link => link.textContent.trim() === 'Album testowy 6').click()`,
    );
    await until(
        `!!document.querySelector('#gallery-categories a[aria-current="page"]') && document.querySelector('#gallery-categories a[aria-current="page"]').textContent.trim() === 'Album testowy 6'`,
    );
    assert.equal(
        await evaluate(
            `document.querySelectorAll('#gallery-categories a').length === 5 && document.querySelectorAll('[aria-label="Zdjęcia galerii"] > button').length === 4`,
        ),
        true,
        'Later selected album remains in the collapsed category list',
    );
    await call('Emulation.setDeviceMetricsOverride', {
        width: 1440,
        height: 1000,
        deviceScaleFactor: 1,
        mobile: false,
    });
    await navigate('/');
    await until(
        `!!document.querySelector('[aria-roledescription="karuzela"] h1')`,
    );
    for (const width of [1920, 1440, 768, 390, 320]) {
        await call('Emulation.setDeviceMetricsOverride', {
            width,
            height: 900,
            deviceScaleFactor: 1,
            mobile: width < 768,
        });
        assert.equal(
            await evaluate(
                'document.documentElement.scrollWidth <= innerWidth',
            ),
            true,
            'Homepage must not overflow the viewport',
        );
        const carouselHeight = await evaluate(
            `document.querySelector('[aria-roledescription="karuzela"]').getBoundingClientRect().height`,
        );
        assert.equal(
            await evaluate(`(() => {
            const items = Array.from(document.querySelectorAll('section[aria-labelledby="news-title"] article'));
            const strip = items[0].parentElement;
            const container = strip.getBoundingClientRect();
            const fullWidth = Math.abs(container.left) < 1 && Math.abs(container.right - document.documentElement.clientWidth) < 1;
            const cards = items.length === 6 && items.every((item, index) => {
                const bounds = item.getBoundingClientRect();
                const image = item.firstElementChild.getBoundingClientRect();
                const copy = item.lastElementChild.getBoundingClientRect();
                return image.bottom <= copy.top + 1 && Math.abs(bounds.top - items[0].getBoundingClientRect().top) < 1
                    && (index === 0 || items[index - 1].getBoundingClientRect().right <= bounds.left);
            });
            strip.scrollLeft = strip.scrollWidth;
            const last = items.at(-1).getBoundingClientRect();
            const reachable = last.right <= container.right + 1;
            strip.scrollLeft = 0;
            return fullWidth && cards && reachable;
        })()`),
            true,
            'News cards must form a full-viewport horizontal strip with reachable later posts',
        );
        assert.equal(
            await evaluate(`(() => {
            const hero = document.querySelector('[aria-roledescription="karuzela"]').getBoundingClientRect();
            const header = document.querySelector('header').getBoundingClientRect();
            return Math.abs(hero.left) < 1 && Math.abs(hero.right - document.documentElement.clientWidth) < 1 && Math.abs(hero.top - header.bottom) < 1;
        })()`),
            true,
            'Homepage carousel must span the viewport directly beneath the header',
        );
        assert.equal(
            await evaluate(`(() => {
            return ['pricing-title', 'contact-title'].every(id => {
                const section = document.querySelector('section[aria-labelledby="' + id + '"]');
                const bounds = section.getBoundingClientRect();
                return Math.abs(bounds.left) < 1 && Math.abs(bounds.right - document.documentElement.clientWidth) < 1 && getComputedStyle(section).backgroundColor !== 'rgba(0, 0, 0, 0)';
            });
        })()`),
            true,
            'Membership and contact section backgrounds must span the viewport',
        );
        assert.equal(
            await evaluate(`(() => {
            const hero = document.querySelector('[aria-roledescription="karuzela"]');
            const content = hero.querySelector('[aria-label="Treść slajdu"]');
            const button = hero.querySelector('a');
            const h = hero.getBoundingClientRect(), b = button.getBoundingClientRect();
            return content.scrollHeight > content.clientHeight && b.top >= h.top && b.bottom <= h.bottom && b.left >= h.left && b.right <= h.right && button.offsetHeight >= 48;
        })()`),
            true,
            'Long slide text must scroll while the complete offer button stays visible',
        );
        await evaluate(
            `document.querySelector('[aria-label="Następny slajd"]').click()`,
        );
        await until(
            `document.querySelector('[aria-roledescription="karuzela"] h1').textContent.includes('Zaplanuj')`,
        );
        assert.equal(
            await evaluate(
                `document.querySelector('[aria-roledescription="karuzela"]').getBoundingClientRect().height`,
            ),
            carouselHeight,
        );
        await evaluate(
            `document.querySelector('[aria-label="Poprzedni slajd"]').click()`,
        );
        await until(
            `document.querySelector('[aria-roledescription="karuzela"] h1').textContent.includes('Ruch')`,
        );
        const shot = await call('Page.captureScreenshot', {
            captureBeyondViewport: false,
        });
        await writeFile(
            `/tmp/activefit-home-modern-${width}.png`,
            Buffer.from(shot.data, 'base64'),
        );
    }
    await evaluate(
        `document.querySelector('[aria-label="Treść slajdu"]').focus()`,
    );
    await call('Input.dispatchKeyEvent', {
        type: 'keyDown',
        key: 'ArrowRight',
        code: 'ArrowRight',
    });
    await call('Input.dispatchKeyEvent', {
        type: 'keyUp',
        key: 'ArrowRight',
        code: 'ArrowRight',
    });
    await until(
        `document.querySelector('[aria-roledescription="karuzela"] h1').textContent.includes('Zaplanuj')`,
    );
    await evaluate(
        `document.querySelector('[aria-roledescription="karuzela"] a').click()`,
    );
    await until(
        `location.pathname === '/oferta' && !!document.querySelector('main h1')`,
    );
    assert.equal(
        await evaluate(`document.querySelectorAll('main h3').length`),
        8,
    );
    await navigate('/');
    await until(`document.querySelectorAll('#oferta h3').length === 6`);
    await evaluate(
        `document.querySelector('#oferta a[href$="/oferta"]').click()`,
    );
    await until(
        `location.pathname === '/oferta' && document.querySelectorAll('main h3').length === 8`,
    );
    await call('Emulation.setDeviceMetricsOverride', {
        width: 1440,
        height: 1000,
        deviceScaleFactor: 1,
        mobile: false,
    });
    await navigate('/register');
    await until(`!!document.getElementById('phone')`);
    await evaluate(
        `(() => { const input = document.getElementById('phone'); input.value = '555 334 333'; input.dispatchEvent(new Event('input', { bubbles: true })); })()`,
    );
    assert.equal(
        await evaluate(
            `new FormData(document.querySelector('form')).get('phone')`,
        ),
        '555 334 333',
    );
    assert.equal(
        await evaluate(`document.getElementById('phone').inputMode`),
        'numeric',
    );
    await navigate('/login');
    await until(`!!document.querySelector('form')`);
    await evaluate(`fetch('/__checkout_test/login-admin', { method: 'POST' })`);
    await navigate('/admin/cennik');
    await until(`!!document.getElementById('kategorie-title')`);
    assert.equal(
        await evaluate(`(() => {
        const category = Array.from(document.querySelectorAll('section[aria-labelledby="kategorie-title"] article')).find(item => item.querySelector('h3').textContent.trim() === 'Zabiegi');
        const button = Array.from(category.querySelectorAll('button')).find(item => item.textContent.trim() === 'Usuń');
        return button.disabled && category.textContent.includes('1 karnet · 1 usługa · Wszystkie ukryte')
            && category.textContent.includes('Ukryte karnety i usługi') && !!category.querySelector('a[href*="/admin/karnety"]');
    })()`),
        true,
        'Hidden assignments must be explained before attempting category deletion',
    );
    const catalogNav = 'nav[aria-label="Sekcje cennika"]';
    for (const [label, heading, action] of [
        ['Usługi', 'uslugi-title', 'Dodaj usługę'],
        ['Karnety', 'karnety-title', 'Dodaj plan karnetu'],
        ['Kategorie', 'kategorie-title', 'Dodaj kategorię'],
    ]) {
        await evaluate(
            `Array.from(document.querySelectorAll(${JSON.stringify(catalogNav + ' a')})).find(link => link.textContent.trim() === ${JSON.stringify(label)}).click()`,
        );
        await until(`!!document.getElementById(${JSON.stringify(heading)})`);
        assert.equal(
            await evaluate(
                `document.querySelector(${JSON.stringify(catalogNav + ' [aria-current="page"]')}).textContent.trim()`,
            ),
            label,
        );
        assert.equal(
            await evaluate(
                `document.querySelector('aside a[aria-current="page"]').textContent.trim()`,
            ),
            'Cennik',
        );
        assert.equal(
            await evaluate(
                `Array.from(document.querySelectorAll('main a')).some(link => link.textContent.trim() === ${JSON.stringify(action)})`,
            ),
            true,
        );
    }
    await navigate('/admin');
    await until(`!!document.querySelector('[data-metric="active"]')`);
    // Grouped administrator menu preserves all destinations and works with keyboard/mobile.
    assert.equal(
        await evaluate(`document.querySelectorAll('aside nav details').length`),
        4,
    );
    assert.equal(
        await evaluate(
            `document.querySelectorAll('nav[aria-label="Menu panelu"] a').length`,
        ),
        16,
    );
    assert.equal(
        await evaluate(
            `document.querySelectorAll('aside nav details[open]').length`,
        ),
        1,
    );
    await evaluate(`document.querySelectorAll('aside nav summary')[1].focus()`);
    await call('Input.dispatchKeyEvent', {
        type: 'keyDown',
        key: ' ',
        code: 'Space',
        windowsVirtualKeyCode: 32,
        text: ' ',
    });
    await call('Input.dispatchKeyEvent', {
        type: 'keyUp',
        key: ' ',
        code: 'Space',
        windowsVirtualKeyCode: 32,
    });
    await until(`document.querySelectorAll('aside nav details')[1].open`);
    const offeringMenuHref = await evaluate(
        `[...document.querySelectorAll('nav[aria-label="Menu panelu"] a')].find((a) => a.textContent.includes('Kafelki oferty')).getAttribute('href')`,
    );
    await evaluate(
        `[...document.querySelectorAll('nav[aria-label="Menu panelu"] a')].find((a) => a.textContent.includes('Kafelki oferty')).click()`,
    );
    await until(
        `location.pathname === ${JSON.stringify(new URL(offeringMenuHref, base).pathname)}`,
    );
    await until(
        `document.querySelector('aside nav a[aria-current="page"]')?.textContent.includes('Kafelki oferty')`,
    );
    assert.equal(
        await evaluate(
            `document.querySelectorAll('aside nav details')[1].open`,
        ),
        true,
    );
    const createOfferingHref = await evaluate(
        `[...document.querySelectorAll('main a')].find((a) => a.textContent.includes('Dodaj'))?.getAttribute('href')`,
    );
    assert.ok(createOfferingHref, 'Offering create destination is required');
    await navigate(createOfferingHref);
    await until(`!!document.querySelector('form')`);
    await until(
        `document.querySelector('aside nav a[aria-current="page"]')?.textContent.includes('Kafelki oferty')`,
    );
    await navigate('/admin');
    await until(`!!document.querySelector('[data-metric="active"]')`);
    const groupedMenuShot = await call('Page.captureScreenshot', {
        captureBeyondViewport: true,
    });
    await writeFile(
        '/tmp/activefit-admin-menu-desktop.png',
        Buffer.from(groupedMenuShot.data, 'base64'),
    );
    await call('Emulation.setDeviceMetricsOverride', {
        width: 390,
        height: 844,
        deviceScaleFactor: 1,
        mobile: true,
    });
    await evaluate(
        `document.querySelector('button[aria-label="Otwórz menu"]').click()`,
    );
    await until(`!!document.querySelector('[role="dialog"] nav')`);
    assert.equal(
        await evaluate(
            `document.querySelectorAll('[role="dialog"] nav details').length`,
        ),
        4,
    );
    await evaluate(
        `[...document.querySelectorAll('[role="dialog"] summary')].find((summary) => summary.textContent.includes('Administracja')).click()`,
    );
    await until(
        `document.querySelector('[role="dialog"]')?.getAnimations({ subtree: true }).every((animation) => animation.playState !== 'running')`,
    );
    const groupedMobileShot = await call('Page.captureScreenshot', {
        captureBeyondViewport: true,
    });
    await writeFile(
        '/tmp/activefit-admin-menu-mobile.png',
        Buffer.from(groupedMobileShot.data, 'base64'),
    );
    const auditMenuHref = await evaluate(
        `[...document.querySelectorAll('[role="dialog"] nav a')].find((a) => a.textContent.includes('Historia zmian')).getAttribute('href')`,
    );
    await evaluate(
        `[...document.querySelectorAll('[role="dialog"] nav a')].find((a) => a.textContent.includes('Historia zmian')).click()`,
    );
    await until(
        `!document.querySelector('[role="dialog"]') && location.pathname === ${JSON.stringify(new URL(auditMenuHref, base).pathname)}`,
    );
    assert.equal(
        await evaluate('document.documentElement.scrollWidth <= innerWidth'),
        true,
    );
    await call('Emulation.setDeviceMetricsOverride', {
        width: 1440,
        height: 1000,
        deviceScaleFactor: 1,
        mobile: false,
    });
    await navigate('/admin');
    await until(`!!document.querySelector('[data-metric="active"]')`);

    assert.equal(
        await evaluate(
            `document.querySelector('[data-metric="active"]').textContent.trim()`,
        ),
        '0',
    );
    assert.equal(
        await evaluate(
            `document.querySelector('[data-metric="sales-total"]').textContent.trim()`,
        ),
        '0,00 zł',
    );
    await evaluate(`fetch('/logout', { method: 'POST' })`);
    await navigate('/cennik');
    await until(`!!document.querySelector('a[href*="/kup-karnet?plan="]')`);
    assert.equal(
        await evaluate(`(() => {
        const categories = Array.from(document.querySelectorAll('[data-category]')).map(el => el.dataset.category);
        const filters = Array.from(document.querySelectorAll('[data-filter]')).map(el => el.dataset.filter);
        return !filters.includes('care') && !filters.includes('training') && filters.length === categories.length + 1
            && filters.filter(value => value !== 'all').every(value => categories.includes(value));
    })()`),
        true,
        'Public filters must omit empty categories and categories with only hidden assignments',
    );
    assert.equal(
        await evaluate(
            `document.getElementById('popular-plans-title') === null && !document.querySelector('main').textContent.includes('Najpopularniejsze karnety')`,
        ),
        true,
    );
    await evaluate(
        `document.querySelector('a[href*="/kup-karnet?plan="]').click()`,
    );
    await until(`!!document.getElementById('purchaser-first-name')`);
    await evaluate(
        `document.querySelectorAll('input[name="membership_plan_id"]')[1].click(); document.querySelectorAll('input[name="holder_choice"]')[1].click()`,
    );
    await until(`!!document.getElementById('holder-email')`);
    await evaluate(`document.querySelector('button[type="submit"]').click()`);
    assert.equal(
        (await state()).orders,
        0,
        'Required fields must block submission',
    );
    await fill('purchaser', 'Ania', 'buyer@example.test');
    await fill('holder', 'Jan', 'holder@example.test');
    await evaluate(`document.querySelector('input[type="checkbox"]').click()`);
    assert.match(
        await evaluate(
            `document.querySelector('aside[aria-label="Podsumowanie zakupu"]').textContent`,
        ),
        /120,50/,
    );
    await evaluate(
        `document.querySelector('button[type="submit"]').click(); document.querySelector('button[type="submit"]').click()`,
    );
    await until(`location.hostname === 'secure.snd.payu.com'`);
    let data = await state();
    assert.equal(data.orders, 1);
    assert.equal(data.payments, 1);
    assert.equal(data.memberships, 0);
    assert.equal(data.order.buyer, 'buyer@example.test');
    assert.equal(data.order.holder, 'holder@example.test');
    assert.equal(data.order.recipient, 'holder@example.test');
    assert.equal(data.order.account, null);
    assert(redirects.some((url) => url.endsWith('/pay/browser-test-token')));
    await navigate(
        `/platnosc/powrot?zamowienie=${data.lastReference}&status=paid`,
    );
    await until(
        `document.querySelector('h1')?.textContent.includes('oczekuje na opłatę')`,
    );
    assert.equal(
        (await state()).memberships,
        0,
        'Browser return cannot issue a pass',
    );
    const confirmation = await fetch(`${base}/__checkout_test/confirm`, {
        method: 'POST',
    });
    assert.equal(confirmation.status, 200);
    await evaluate(
        `[...document.querySelectorAll('button')].find((button) => button.textContent.includes('Odśwież stan')).click()`,
    );
    await until(
        `document.querySelector('h1')?.textContent.includes('czeka na aktywację')`,
    );
    data = await state();
    assert.equal(data.memberships, 1);
    assert.equal(data.deliveries, 1);
    assert.equal(data.membership.startsOn, null);
    assert.equal(data.membership.balance, 8);
    const pdf = await evaluate(`(async () => {
        const link = [...document.querySelectorAll('a')].find((item) => item.textContent.includes('Pobierz PDF karnetu'));
        if (!link) throw new Error('Missing PDF download link');
        const response = await fetch(link.href);
        const bytes = new Uint8Array(await response.arrayBuffer());
        return { status: response.status, type: response.headers.get('Content-Type'), prefix: new TextDecoder().decode(bytes.slice(0, 5)) };
    })()`);
    assert.deepEqual(pdf, {
        status: 200,
        type: 'application/pdf',
        prefix: '%PDF-',
    });
    await navigate('/kup-karnet');
    await until(`!!document.getElementById('purchaser-first-name')`);
    await evaluate(`document.cookie = 'checkout_test_gateway=timeout; path=/'`);
    await fill('purchaser', 'Ania', 'buyer@example.test');
    await evaluate(
        `document.querySelector('input[type="checkbox"]').click(); document.querySelector('button[type="submit"]').click()`,
    );
    await until(
        `document.querySelector('h1')?.textContent.includes('Sprawdzamy płatność')`,
    );
    assert.equal(
        await evaluate(`!!document.querySelector('button[type="submit"]')`),
        false,
    );
    assert.equal((await state()).orders, 2);
    assert.equal((await state()).memberships, 1);
    await call('Emulation.setDeviceMetricsOverride', {
        width: 390,
        height: 844,
        deviceScaleFactor: 1,
        mobile: true,
    });
    await navigate('/kup-karnet');
    await until(`!!document.getElementById('purchaser-first-name')`);
    await evaluate(
        `document.cookie = 'checkout_test_gateway=; path=/'; document.querySelectorAll('input[name="holder_choice"]')[1].click()`,
    );
    await until(`!!document.getElementById('holder-email')`);
    assert.equal(
        await evaluate('document.documentElement.scrollWidth <= innerWidth'),
        true,
        'Mobile checkout overflows',
    );
    const shot = await call('Page.captureScreenshot', {
        captureBeyondViewport: true,
    });
    await writeFile(
        '/tmp/activefit-checkout-mobile.png',
        Buffer.from(shot.data, 'base64'),
    );
    await evaluate(`fetch('/__checkout_test/deliver', { method: 'POST' })`);
    await evaluate(`fetch('/__checkout_test/login-admin', { method: 'POST' })`);
    await call('Emulation.setDeviceMetricsOverride', {
        width: 1440,
        height: 1000,
        deviceScaleFactor: 1,
        mobile: false,
    });
    await navigate('/admin/wysylki-pdf');
    await until(
        `document.querySelector('h1')?.textContent.includes('Wysyłki PDF')`,
    );
    assert.equal(
        await evaluate(
            `document.body.textContent.includes('holder@example.test')`,
        ),
        false,
    );
    await evaluate(
        `[...document.querySelectorAll('button')].find((button) => button.textContent.includes('Wyślij ponownie')).click()`,
    );
    await until(`!!document.querySelector('[role="dialog"]')`);
    await evaluate(
        `[...document.querySelector('[role="dialog"]').querySelectorAll('button')].find((button) => button.textContent.includes('Anuluj')).click()`,
    );
    assert.equal((await state()).deliveries, 1);
    await evaluate(
        `[...document.querySelectorAll('button')].find((button) => button.textContent.includes('Wyślij ponownie')).click()`,
    );
    await until(`!!document.querySelector('[role="dialog"]')`);
    await evaluate(
        `[...document.querySelector('[role="dialog"]').querySelectorAll('button')].find((button) => button.textContent.includes('Potwierdź wysyłkę')).click()`,
    );
    await until(
        `!document.querySelector('[role="dialog"]') && document.body.textContent.includes('Ponowna wysyłka')`,
    );
    assert.equal((await state()).deliveries, 2);
    await evaluate(`document.cookie = 'checkout_test_mail=fail; path=/'`);
    await evaluate(`fetch('/__checkout_test/deliver', { method: 'POST' })`);
    await navigate('/admin/wysylki-pdf');
    await until(`document.body.textContent.includes('Wysyłka nieudana')`);
    assert.equal(
        await evaluate('document.documentElement.scrollWidth <= innerWidth'),
        true,
    );
    await call('Emulation.setDeviceMetricsOverride', {
        width: 390,
        height: 844,
        deviceScaleFactor: 1,
        mobile: true,
    });
    assert.equal(
        await evaluate('document.documentElement.scrollWidth <= innerWidth'),
        true,
    );
    const deliveryShot = await call('Page.captureScreenshot', {
        captureBeyondViewport: true,
    });
    await writeFile(
        '/tmp/activefit-deliveries-mobile.png',
        Buffer.from(deliveryShot.data, 'base64'),
    );
    await evaluate(
        `fetch('/__checkout_test/login-customer', { method: 'POST' })`,
    );
    await navigate('/moje-zamowienia');
    await until(
        `document.querySelector('h1')?.textContent.includes('Moje zamówienia')`,
    );
    assert.equal(
        await evaluate(`document.querySelectorAll('article').length`),
        3,
        'Guest purchases must remain separate',
    );
    for (const label of [
        'Recepcja',
        'Gotówka',
        'Karta w recepcji',
        'jest aktywny',
        'ustalony termin',
        'okres karnetu zakończony',
    ]) {
        assert.equal(
            await evaluate(
                `document.body.textContent.includes(${JSON.stringify(label)})`,
            ),
            true,
            label,
        );
    }
    assert.equal(
        await evaluate('document.documentElement.scrollWidth <= innerWidth'),
        true,
    );
    const historyShot = await call('Page.captureScreenshot', {
        captureBeyondViewport: true,
    });
    await writeFile(
        '/tmp/activefit-orders-mobile.png',
        Buffer.from(historyShot.data, 'base64'),
    );
    await evaluate(
        `[...document.querySelectorAll('article')].find((row) => row.textContent.includes('ustalony termin')).querySelector('a').click()`,
    );
    await until(
        `document.querySelector('h1')?.textContent.includes('ustalony termin')`,
    );
    assert.equal(
        await evaluate(
            `document.body.textContent.includes('bez kolejnej aktywacji')`,
        ),
        true,
    );
    assert.equal(
        await evaluate(`!!document.querySelector('button[type="submit"]')`),
        false,
    );
    await navigate('/moje-karnety');
    await until(
        `document.querySelector('h1')?.textContent.includes('Moje karnety')`,
    );
    assert.equal(
        await evaluate(`document.querySelectorAll('article').length`),
        2,
        'Current membership tab must exclude expired and guest passes',
    );
    assert.equal(
        await evaluate('document.documentElement.scrollWidth <= innerWidth'),
        true,
    );
    const membershipTabs = 'nav[aria-label="Status karnetów"]';
    assert.equal(
        await evaluate(
            `document.querySelector('${membershipTabs} a[aria-current="page"]').textContent.includes('Obecne')`,
        ),
        true,
    );
    await evaluate(
        `document.querySelector('${membershipTabs} a[href*="status=archived"]').click()`,
    );
    await until(
        `location.search.includes('status=archived') && document.querySelectorAll('article').length === 1`,
    );
    assert.equal(
        await evaluate(
            `document.querySelector('article').textContent.includes('okres karnetu zakończony') && !document.querySelector('article').textContent.includes('ustalony termin')`,
        ),
        true,
    );
    assert.equal(
        await evaluate('document.documentElement.scrollWidth <= innerWidth'),
        true,
    );
    await evaluate(
        `document.querySelector('${membershipTabs} a:not([href*="status=archived"])').click()`,
    );
    await until(
        `!location.search.includes('status=archived') && document.querySelectorAll('article').length === 2`,
    );
    const ownShot = await call('Page.captureScreenshot', {
        captureBeyondViewport: true,
    });
    await writeFile(
        '/tmp/activefit-memberships-mobile.png',
        Buffer.from(ownShot.data, 'base64'),
    );
    await evaluate(
        `[...document.querySelectorAll('article')].find((row) => row.textContent.includes('ustalony termin')).querySelector('a').click()`,
    );
    await until(`document.body.textContent.includes('Historia wejść')`);
    assert.equal(
        await evaluate(
            `document.body.textContent.includes('ponownej aktywacji')`,
        ),
        true,
    );
    const ownPdf = await evaluate(
        `(async () => { const link = [...document.querySelectorAll('a')].find((item) => item.textContent.includes('Pobierz PDF')); const response = await fetch(link.href); const bytes = new Uint8Array(await response.arrayBuffer()); return { status: response.status, prefix: new TextDecoder().decode(bytes.slice(0, 5)) }; })()`,
    );
    assert.deepEqual(ownPdf, { status: 200, prefix: '%PDF-' });
    await navigate('/kup-karnet');
    await until(`!!document.getElementById('purchaser-first-name')`);
    await evaluate(
        `document.cookie = 'checkout_test_gateway=reject; path=/'; document.querySelector('input[type="checkbox"]').click(); document.querySelector('button[type="submit"]').click()`,
    );
    await until(
        `document.querySelector('h1')?.textContent.includes('Płatność nieudana')`,
    );
    const failedReference = (await state()).lastReference;
    const failedOrders = (await state()).orders;
    await navigate('/moje-zamowienia');
    await until(`document.querySelectorAll('article').length === 4`);
    await evaluate(
        `[...document.querySelectorAll('article')].find((row) => row.textContent.includes('Płatność nieudana')).querySelector('a').click()`,
    );
    await until(
        `document.querySelector('h1')?.textContent.includes('Płatność nieudana')`,
    );
    await evaluate(
        `document.cookie = 'checkout_test_gateway=; path=/'; document.querySelector('button[type="submit"]').click()`,
    );
    await until(`location.hostname === 'secure.snd.payu.com'`);
    assert.equal(
        (await state()).orders,
        failedOrders,
        'Retry must retain the same order',
    );
    await navigate(
        `/platnosc/powrot?zamowienie=${failedReference}&status=paid`,
    );
    await until(
        `document.querySelector('h1')?.textContent.includes('oczekuje na opłatę')`,
    );
    assert.equal(
        await evaluate(
            `document.body.textContent.includes('karnet jest aktywny')`,
        ),
        false,
    );
    await call('Emulation.setDeviceMetricsOverride', {
        width: 1440,
        height: 1000,
        deviceScaleFactor: 1,
        mobile: false,
    });
    await navigate('/moje-zamowienia');
    await until(`document.querySelectorAll('article').length === 4`);
    assert.equal(
        await evaluate('document.documentElement.scrollWidth <= innerWidth'),
        true,
    );
    await evaluate(
        `fetch('/__checkout_test/confirm-latest', { method: 'POST' })`,
    );
    await navigate('/moje-karnety');
    await until(`document.querySelectorAll('article').length === 3`);
    await evaluate(
        `[...document.querySelectorAll('article')].find((row) => row.textContent.includes('czeka na aktywację')).querySelector('a').click()`,
    );
    await until(`document.body.textContent.includes('Historia wejść')`);
    assert.equal(
        await evaluate(`document.body.textContent.includes('Ważny od')`),
        false,
        'Pending pass must not show invented start date',
    );
    assert.equal(
        await evaluate(
            `document.body.textContent.includes('pierwszej wizycie')`,
        ),
        true,
    );
    await evaluate(`fetch('/__checkout_test/login-staff', { method: 'POST' })`);
    await navigate('/recepcja/karnety');
    await until(
        `document.querySelector('h1')?.textContent.includes('Obsługa karnetów')`,
    );
    assert.equal(
        await evaluate(
            `!!document.querySelector('aside a[href$="/moje-karnety"], aside a[href$="/moje-zamowienia"]')`,
        ),
        false,
    );
    await evaluate(
        `document.querySelector('a[href="/recepcja/karnety/sprzedaz"]').click()`,
    );
    await until(`!!document.getElementById('purchaser-first-name')`);
    await fill('purchaser', 'Maria', 'reception@example.test');
    await evaluate(
        `(() => { const select = document.getElementById('plan'); select.value = [...select.options].find((item) => item.textContent.includes('8 wejść')).value; select.dispatchEvent(new Event('change', { bubbles: true })); document.querySelector('input[value="card"]').click(); document.querySelector('button[type="submit"]').click(); })()`,
    );
    const beforeSale = (await state()).orders;
    const dialogButton = async (text) =>
        evaluate(
            `[...document.querySelector('[role="dialog"]').querySelectorAll('button')].find((button) => button.textContent.includes(${JSON.stringify(text)})).click()`,
        );
    const pageButton = async (text) =>
        evaluate(
            `[...document.querySelectorAll('button')].find((button) => button.textContent.includes(${JSON.stringify(text)})).click()`,
        );
    await until(`!!document.querySelector('[role="dialog"]')`);
    await dialogButton('Anuluj');
    assert.equal((await state()).orders, beforeSale);
    await evaluate(`document.querySelector('button[type="submit"]').click()`);
    await until(`!!document.querySelector('[role="dialog"]')`);
    await dialogButton('Zapisz zamówienie');
    await until(
        `document.body.textContent.includes('Oczekuje na potwierdzenie opłaty w recepcji')`,
    );
    assert.equal((await state()).orders, beforeSale + 1);
    assert.equal(
        await evaluate(`document.body.textContent.includes('Aktywuj karnet')`),
        false,
    );
    await pageButton('Potwierdź otrzymanie opłaty');
    await until(`!!document.querySelector('[role="dialog"]')`);
    await dialogButton('Potwierdź');
    await until(`document.body.textContent.includes('Aktywuj karnet')`);
    const receptionActivationPath = await evaluate('location.pathname');
    await navigate('/recepcja/karnety');
    await until(
        `!!document.querySelector('a[href="${receptionActivationPath}?open_activation=1"]')`,
    );
    await evaluate(
        `document.querySelector('a[href="${receptionActivationPath}?open_activation=1"]').click()`,
    );
    await until(`!!document.querySelector('[role="dialog"]')`);
    await dialogButton('Anuluj');
    assert.equal((await state()).latestMembership.startsOn, null);
    assert.equal((await state()).latestMembership.balance, 8);
    const receiptPdf = async () =>
        evaluate(`(async () => {
        const link = Array.from(document.querySelectorAll('a')).find(link => link.textContent.includes('Pobierz PDF karnetu'));
        const response = await fetch(link.href);
        if (!response.ok) throw new Error('Receipt PDF unavailable');
        const bytes = new Uint8Array(await response.arrayBuffer());
        return btoa(String.fromCharCode(...bytes));
    })()`);
    const pendingReceiptPdf = await receiptPdf();
    await pageButton('Aktywuj karnet');
    await until(`!!document.querySelector('[role="dialog"]')`);
    await dialogButton('Anuluj');
    assert.equal((await state()).latestMembership.startsOn, null);
    await pageButton('Aktywuj karnet');
    await until(`!!document.querySelector('[role="dialog"] #activation-date')`);
    const initialActivationDate = await evaluate(
        `document.getElementById('activation-date').value`,
    );
    assert.match(initialActivationDate, /^\d{2}\.\d{2}\.\d{4}$/);
    const enterActivationDate = (date) =>
        evaluate(`(() => {
        const field = document.getElementById('activation-date');
        field.value = ${JSON.stringify(date)};
        field.dispatchEvent(new Event('input', { bubbles: true }));
    })()`);
    await enterActivationDate('31.02.2026');
    await dialogButton('Potwierdź aktywację');
    assert.equal(
        await evaluate(
            `document.getElementById('activation-date').validity.valid`,
        ),
        false,
    );
    assert.equal((await state()).latestMembership.startsOn, null);

    const previousDay = new Date(
        initialActivationDate.split('.').reverse().join('-') + 'T12:00:00Z',
    );
    previousDay.setUTCDate(previousDay.getUTCDate() - 1);
    const customActivationDate = previousDay.toISOString().slice(0, 10);
    await enterActivationDate(
        customActivationDate.split('-').reverse().join('.'),
    );
    await dialogButton('Potwierdź aktywację');
    await until(`document.body.textContent.includes('Odlicz jedno wejście')`);
    assert.equal(
        (await state()).latestMembership.startsOn.slice(0, 10),
        customActivationDate,
        'Activation uses the staff-selected date',
    );
    const activatedReceiptPdf = await receiptPdf();
    assert.notEqual(
        activatedReceiptPdf,
        pendingReceiptPdf,
        'PDF download must update after activation instead of reusing the pending artifact',
    );
    await writeFile(
        '/tmp/activefit-activated-pass.pdf',
        Buffer.from(activatedReceiptPdf, 'base64'),
    );

    assert.equal(
        (await state()).latestMembership.balance,
        8,
        'Activation must not redeem an entry',
    );
    assert.equal(
        await evaluate(`document.body.textContent.includes('Aktywuj karnet')`),
        false,
    );
    const beforeEntry = (await state()).entries;
    await pageButton('Odlicz jedno wejście');
    await until(`!!document.querySelector('[role="dialog"]')`);
    await dialogButton('Potwierdź');
    await until(
        `!document.querySelector('[role="dialog"]') && document.body.textContent.includes('jedno wejście')`,
    );
    assert.equal((await state()).latestMembership.balance, 7);
    assert.equal((await state()).entries, beforeEntry + 1);
    await navigate('/recepcja/karnety');
    await until(
        `!!document.getElementById('holder-search') && document.querySelectorAll('article').length > 0 && document.body.textContent.includes('Wszystkich zakupów')`,
    );
    await evaluate(
        `(() => { const field = document.getElementById('holder-search'); field.value = '600 111 222'; field.dispatchEvent(new Event('input', { bubbles: true })); })()`,
    );
    await evaluate(`document.querySelector('button[type="submit"]').click()`);
    await until(
        `document.querySelectorAll('article').length >= 2 && document.body.textContent.includes('Znalezionych zakupów')`,
    );
    assert.equal(
        await evaluate(
            `document.body.textContent.includes('Maria Testowy') && document.body.textContent.includes('Jan Testowy')`,
        ),
        true,
        'Shared phone must show separate holders',
    );
    assert.equal(
        await evaluate(`location.search.includes('600')`),
        false,
        'Search phone must not enter URL',
    );
    await pageButton('Pokaż wszystkie');
    await until(
        `document.body.textContent.includes('Wszystkich zakupów') && document.getElementById('holder-search').value === '' && document.querySelectorAll('article').length > 0`,
    );
    await call('Emulation.setDeviceMetricsOverride', {
        width: 390,
        height: 844,
        deviceScaleFactor: 1,
        mobile: true,
    });
    assert.equal(
        await evaluate('document.documentElement.scrollWidth <= innerWidth'),
        true,
    );
    const staffShot = await call('Page.captureScreenshot', {
        captureBeyondViewport: true,
    });
    await writeFile(
        '/tmp/activefit-staff-mobile.png',
        Buffer.from(staffShot.data, 'base64'),
    );
    await evaluate(
        `fetch('/__checkout_test/login-empty-customer', { method: 'POST' })`,
    );
    await navigate('/moje-karnety');
    await until(
        `document.body.textContent.includes('Nie masz jeszcze karnetów')`,
    );
    assert.equal(
        await evaluate(`document.querySelectorAll('article').length`),
        0,
    );
    await evaluate(`fetch('/__checkout_test/login-admin', { method: 'POST' })`);
    await navigate('/admin/sprzedaz');
    await until(
        `document.querySelector('h1')?.textContent.includes('Sprzedaż i karnety')`,
    );
    const salesActivationLink = 'article a[href$="?open_activation=1"]';
    await until(
        `!!document.querySelector(${JSON.stringify(salesActivationLink)})`,
    );
    await evaluate(
        `document.querySelector(${JSON.stringify(salesActivationLink)}).click()`,
    );
    await until(`!!document.querySelector('[role="dialog"] #activation-date')`);
    assert.match(
        await evaluate(`document.getElementById('activation-date').value`),
        /^\d{2}\.\d{2}\.\d{4}$/,
    );
    await dialogButton('Anuluj');
    await until(`!document.querySelector('[role="dialog"]')`);
    await navigate('/admin/sprzedaz');
    await until(
        `document.querySelector('h1')?.textContent.includes('Sprzedaż i karnety')`,
    );
    await evaluate(
        `(() => { const method = document.getElementById('method'); method.value = 'card'; method.dispatchEvent(new Event('change', { bubbles: true })); document.querySelectorAll('form')[0].querySelector('button[type="submit"]').click(); })()`,
    );
    await until(
        `document.querySelectorAll('article').length > 0 && [...document.querySelectorAll('article')].every((row) => row.textContent.includes('Karta w recepcji'))`,
    );
    await evaluate(
        `(() => { const field = document.getElementById('sales-phone'); field.value = '600 111 222'; field.dispatchEvent(new Event('input', { bubbles: true })); })()`,
    );
    await evaluate(
        `document.querySelectorAll('form')[1].querySelector('button[type="submit"]').click()`,
    );
    await until(
        `document.querySelectorAll('article').length >= 2 && document.getElementById('method').value === ''`,
    );
    assert.equal(await evaluate(`location.search.includes('600')`), false);
    await pageButton('Wyczyść wyszukiwanie');
    await until(`document.getElementById('sales-phone').value === ''`);
    await evaluate(
        `[...document.querySelectorAll('article')].find((row) => row.textContent.includes('Maria Testowy')).querySelector('a').click()`,
    );
    await until(`document.body.textContent.includes('Próby płatności')`);
    assert.equal(
        await evaluate(
            `document.body.textContent.includes('Sprzedaż zapisał') && document.body.textContent.includes('Potwierdzona')`,
        ),
        true,
    );
    await evaluate(
        `[...document.querySelectorAll('a')].find((link) => link.textContent.includes('Historia operacji tego zakupu')).click()`,
    );
    await until(
        `document.querySelector('h1')?.textContent.includes('Historia zmian')`,
    );
    assert.equal(
        await evaluate(`document.querySelectorAll('[data-audit-id]').length`),
        5,
        'Audit must contain only this receipt sale and visit',
    );
    assert.equal(
        await evaluate(
            `document.body.textContent.includes('reception@example.test')`,
        ),
        false,
    );
    await evaluate(
        `[...document.querySelectorAll('a')].find((link) => link.textContent.includes('Wróć do szczegółów sprzedaży')).click()`,
    );
    await until(`document.body.textContent.includes('Próby płatności')`);
    await evaluate(
        `[...document.querySelectorAll('a')].find((link) => link.textContent.includes('Wysyłki PDF tego zakupu')).click()`,
    );
    await until(
        `document.querySelector('h1')?.textContent.includes('Wysyłki PDF')`,
    );
    assert.equal(
        await evaluate(`document.querySelectorAll('article').length`),
        1,
        'Delivery filter must exclude other orders',
    );
    assert.equal(
        await evaluate(
            `document.body.textContent.includes('reception@example.test')`,
        ),
        false,
    );
    await navigate('/admin/sprzedaz');
    await until(
        `document.querySelector('h1')?.textContent.includes('Sprzedaż i karnety')`,
    );
    await call('Emulation.setDeviceMetricsOverride', {
        width: 390,
        height: 844,
        deviceScaleFactor: 1,
        mobile: true,
    });
    assert.equal(
        await evaluate('document.documentElement.scrollWidth <= innerWidth'),
        true,
    );
    const salesShot = await call('Page.captureScreenshot', {
        captureBeyondViewport: true,
    });
    await writeFile(
        '/tmp/activefit-admin-sales-mobile.png',
        Buffer.from(salesShot.data, 'base64'),
    );
    await navigate('/admin/klienci');
    await until(`!!document.getElementById('customer-query')`);
    await evaluate(
        `(() => { const field = document.getElementById('customer-query'); field.value = 'customer@example.test'; field.dispatchEvent(new Event('input', { bubbles: true })); })()`,
    );
    await evaluate(
        `document.querySelector('main form button[type="submit"]').click()`,
    );
    await until(
        `document.querySelectorAll('main article').length === 1 && document.querySelector('main article').textContent.includes('Alicja Testowa')`,
    );
    assert.equal(
        await evaluate(
            `location.href.includes('customer%40') || location.href.includes('customer@example.test')`,
        ),
        false,
    );
    await evaluate(
        `Array.from(document.querySelectorAll('main article a')).find(link => link.textContent.includes('Szczegóły i karnety')).click()`,
    );
    await until(
        `document.querySelector('main h1')?.textContent.includes('Alicja Testowa') && document.querySelectorAll('main article').length > 0`,
    );
    assert.equal(
        await evaluate(
            `!!document.querySelector('aside a[href$="/admin/klienci"]')`,
        ),
        true,
    );
    assert.equal(
        await evaluate(
            `document.querySelector('main').textContent.includes('Karnety i historia zamówień')`,
        ),
        true,
    );
    await navigate('/admin/klienci');
    await until(`!!document.getElementById('customer-query')`);
    await pageButton('Wyczyść wyszukiwanie');
    await until(
        `!document.querySelector('main').textContent.includes('Wyczyść wyszukiwanie')`,
    );
    await evaluate(
        `document.querySelector('nav[aria-label="Lista klientów"] a[href*="tab=guests"]').click()`,
    );
    await until(
        `location.search.includes('tab=guests') && document.querySelectorAll('main article').length > 0`,
    );
    assert.equal(
        await evaluate(
            `document.querySelector('main').textContent.includes('Każdy zakup pokazujemy osobno') && document.querySelector('main article').textContent.includes('Bez konta')`,
        ),
        true,
    );
    for (const width of [390, 320]) {
        await call('Emulation.setDeviceMetricsOverride', {
            width,
            height: 900,
            deviceScaleFactor: 1,
            mobile: true,
        });
        assert.equal(
            await evaluate(
                'document.documentElement.scrollWidth <= innerWidth',
            ),
            true,
            'Customer directory must fit narrow screens',
        );
    }
    await call('Emulation.setDeviceMetricsOverride', {
        width: 1440,
        height: 1000,
        deviceScaleFactor: 1,
        mobile: false,
    });
    await navigate('/admin');
    await until(`!!document.querySelector('[data-metric="active"]')`);
    assert.equal(
        await evaluate(
            `document.querySelector('[data-metric="customers"]').textContent.trim()`,
        ),
        '2',
    );
    assert.equal(
        await evaluate(
            `document.querySelector('[data-metric="active"]').textContent.trim()`,
        ),
        '2',
        'Pending/scheduled/expired passes must not count as active',
    );
    assert.equal(
        await evaluate(
            `document.querySelector('[data-metric="expiring"]').textContent.trim()`,
        ),
        '0',
    );
    assert.equal(
        await evaluate(
            `document.querySelector('[data-metric="sales-count"]').textContent.trim()`,
        ),
        '6',
    );
    assert.equal(
        await evaluate(
            `document.querySelector('[data-metric="sales-total"]').textContent.trim()`,
        ),
        '881,00 zł',
    );
    await call('Emulation.setDeviceMetricsOverride', {
        width: 1440,
        height: 1000,
        deviceScaleFactor: 1,
        mobile: false,
    });
    assert.equal(
        await evaluate('document.documentElement.scrollWidth <= innerWidth'),
        true,
    );
    const modernDashboardDesktop = await call('Page.captureScreenshot', {
        captureBeyondViewport: true,
    });
    await writeFile(
        '/tmp/activefit-dashboard-modern-desktop.png',
        Buffer.from(modernDashboardDesktop.data, 'base64'),
    );
    await call('Emulation.setDeviceMetricsOverride', {
        width: 390,
        height: 844,
        deviceScaleFactor: 1,
        mobile: true,
    });
    assert.equal(
        await evaluate('document.documentElement.scrollWidth <= innerWidth'),
        true,
    );
    const modernDashboardMobile = await call('Page.captureScreenshot', {
        captureBeyondViewport: true,
    });
    await writeFile(
        '/tmp/activefit-dashboard-modern-mobile.png',
        Buffer.from(modernDashboardMobile.data, 'base64'),
    );
    await evaluate(
        `(() => { for (const [id, value] of [['sales-from', '01.01.2000'], ['sales-to', '02.01.2000']]) { const input = document.getElementById(id); input.value = value; input.dispatchEvent(new Event('input', { bubbles: true })); } })()`,
    );
    await evaluate(`document.querySelector('button[type="submit"]').click()`);
    await until(
        `document.querySelector('[data-metric="sales-count"]')?.textContent.trim() === '0'`,
    );
    assert.equal(
        await evaluate(
            `document.querySelector('[data-metric="active"]').textContent.trim()`,
        ),
        '2',
    );
    assert.equal(
        await evaluate(`document.querySelectorAll('article').length`),
        7,
        'Recent orders must remain independent of sales date window',
    );
    assert.equal(
        await evaluate('document.documentElement.scrollWidth <= innerWidth'),
        true,
    );
    const dashboardShot = await call('Page.captureScreenshot', {
        captureBeyondViewport: true,
    });
    await writeFile(
        '/tmp/activefit-admin-dashboard-mobile.png',
        Buffer.from(dashboardShot.data, 'base64'),
    );
    await call('Emulation.setDeviceMetricsOverride', {
        width: 320,
        height: 740,
        deviceScaleFactor: 1,
        mobile: true,
    });
    assert.equal(
        await evaluate('document.documentElement.scrollWidth <= innerWidth'),
        true,
    );
    await call('Emulation.setDeviceMetricsOverride', {
        width: 390,
        height: 844,
        deviceScaleFactor: 1,
        mobile: true,
    });
    // Publication must sanitize stored content and keep its confirmation boundary.
    await navigate('/admin/cms/regulamin/nowa-wersja');
    await until(`!!document.querySelector('[contenteditable="true"]')`);
    const regulationMarkup =
        '<h2>Regulamin regresyjny</h2>\n\n<ol>\n<li>\nPierwszy punkt regulaminu.\n</li>\n<li>\nDrugi punkt.<br>Kolejna linia punktu.\n</li>\n</ol>\n<script>window.__cmsXss = true</script><a href="javascript:alert(1)">Treść testowa</a>';
    await evaluate(
        `(() => { const editor = document.querySelector('[contenteditable="true"]'); editor.innerHTML = ${JSON.stringify(regulationMarkup)}; editor.dispatchEvent(new Event('input', { bubbles: true })); })()`,
    );
    const firstRegulationLineOffset = () =>
        evaluate(`(() => {
        const item = document.querySelector('.rich-text ol > li');
        const text = item.firstChild;
        const offset = text.textContent.indexOf('Pierwszy');
        const range = document.createRange(); range.setStart(text, offset); range.setEnd(text, offset + 1);
        return range.getBoundingClientRect().top - item.getBoundingClientRect().top;
    })()`);
    const editorLineOffset = await firstRegulationLineOffset();
    await evaluate(`document.querySelector('button[type="submit"]').click()`);
    await until(`!!document.querySelector('[role="dialog"]')`);
    await until(
        `document.querySelector('[role="dialog"]')?.contains(document.activeElement)`,
    );
    await call('Input.dispatchKeyEvent', {
        type: 'keyDown',
        key: 'Escape',
        code: 'Escape',
        windowsVirtualKeyCode: 27,
    });
    await call('Input.dispatchKeyEvent', {
        type: 'keyUp',
        key: 'Escape',
        code: 'Escape',
        windowsVirtualKeyCode: 27,
    });
    await until(`!document.querySelector('[role="dialog"]')`);
    await evaluate(`document.querySelector('button[type="submit"]').click()`);
    await until(`!!document.querySelector('[role="dialog"]')`);
    await dialogButton('Potwierdź zapis');
    await until(
        `document.querySelector('h1')?.textContent.trim() === 'Regulamin'`,
    );
    await pageButton('Opublikuj');
    await until(`!!document.querySelector('[role="dialog"]')`);
    await dialogButton('Opublikuj regulamin');
    await until(`!document.querySelector('[role="dialog"]')`);
    await navigate('/regulamin');
    await until(
        `location.pathname === '/regulamin' && document.querySelectorAll('.rich-text ol > li').length === 2`,
    );
    assert.equal(
        await evaluate(
            `document.querySelectorAll('.rich-text ol > li').length`,
        ),
        2,
    );
    assert.equal(
        Math.abs((await firstRegulationLineOffset()) - editorLineOffset) < 1,
        true,
        'HTML formatting newlines must not move numbered-list text below its marker after publication',
    );
    assert.equal(
        await evaluate(`!!document.querySelector('.rich-text li br')`),
        true,
        'Explicit line breaks must remain available',
    );
    assert.equal(
        await evaluate(
            `!!document.querySelector('a[href^="javascript:"]') || window.__cmsXss === true`,
        ),
        false,
    );
    assert.equal(
        await evaluate(`document.body.textContent.includes('window.__cmsXss')`),
        false,
    );
    assert.equal(
        await evaluate('document.documentElement.scrollWidth <= innerWidth'),
        true,
    );

    // Administrator retains the full operational menu after opening personal pages.
    await call('Emulation.setDeviceMetricsOverride', {
        width: 1440,
        height: 1000,
        deviceScaleFactor: 1,
        mobile: false,
    });
    await navigate('/admin');
    await until(`!!document.querySelector('[data-metric="active"]')`);
    await evaluate(
        `(() => { const link = document.querySelector('aside a[href$="/settings/profile"]'); link.closest('details').open = true; link.click(); })()`,
    );
    await until(`!!document.getElementById('first_name')`);
    assert.equal(
        await evaluate(
            `document.querySelectorAll('nav[aria-label="Menu panelu"] a').length`,
        ),
        16,
    );
    assert.equal(
        await evaluate(
            `document.querySelector('aside a[href$="/settings/profile"]').getAttribute('aria-current')`,
        ),
        'page',
    );
    const administratorMenu = await evaluate(
        `Array.from(document.querySelectorAll('nav[aria-label="Menu panelu"] a'), link => ({path: new URL(link.href).pathname, label: link.textContent.trim()}))`,
    );
    assert.ok(
        administratorMenu.every(
            (item) =>
                !['/moje-karnety', '/moje-zamowienia'].includes(item.path),
        ),
    );
    for (const item of administratorMenu) {
        await navigate(item.path);
        await until(
            `location.pathname === ${JSON.stringify(item.path)} && document.querySelectorAll('nav[aria-label="Menu panelu"] a').length === 16`,
        );
        assert.deepEqual(
            await evaluate(
                `Array.from(document.querySelectorAll('nav[aria-label="Menu panelu"] a'), link => ({path: new URL(link.href).pathname, label: link.textContent.trim()}))`,
            ),
            administratorMenu,
            `Administrator menu changed on ${item.path}`,
        );
    }
    for (const path of [
        '/settings/appearance',
        '/moje-karnety',
        '/moje-zamowienia',
        '/settings/profile',
    ]) {
        await navigate(path);
        await until(
            `!!document.querySelector('aside a[href$="/admin/pracownicy"]')`,
        );
        assert.equal(
            await evaluate(
                `document.querySelectorAll('nav[aria-label="Menu panelu"] a').length`,
            ),
            16,
        );
    }
    await call('Emulation.setDeviceMetricsOverride', {
        width: 390,
        height: 844,
        deviceScaleFactor: 1,
        mobile: true,
    });
    await evaluate(
        `document.querySelector('button[aria-label="Otwórz menu"]').click()`,
    );
    await until(
        `!!document.querySelector('[role="dialog"] nav a[href$="/admin/pracownicy"]')`,
    );
    assert.equal(
        await evaluate(
            `document.querySelectorAll('[role="dialog"] nav a').length`,
        ),
        16,
    );
    await call('Input.dispatchKeyEvent', {
        type: 'keyDown',
        key: 'Escape',
        code: 'Escape',
    });
    await call('Input.dispatchKeyEvent', {
        type: 'keyUp',
        key: 'Escape',
        code: 'Escape',
    });
    await until(`!document.querySelector('[role="dialog"]')`);

    // Update only the current profile; email changes are intentionally outside this synthetic flow.
    await evaluate(
        `fetch('/__checkout_test/login-customer', { method: 'POST' })`,
    );
    await navigate('/settings/profile');
    await until(`!!document.getElementById('first_name')`);
    assert.equal(
        await evaluate(
            `/^[1-9][0-9]{8}$/.test(document.getElementById('phone').value)`,
        ),
        true,
        'Existing Polish account phones must be displayed without the country prefix',
    );
    assert.equal(
        await evaluate(
            `document.querySelectorAll('nav[aria-label="Menu panelu"] a').length`,
        ),
        3,
    );
    assert.equal(
        await evaluate(`!!document.querySelector('nav a[href$="/settings/security"]')`),
        false,
    );
    assert.equal(
        await evaluate(`!!document.querySelector('aside a[href$="/admin"]')`),
        false,
    );
    await evaluate(
        `(() => { const field = document.getElementById('first_name'); field.value = 'AlicjaRegresja'; field.dispatchEvent(new Event('input', { bubbles: true })); })()`,
    );
    await evaluate(`document.querySelector('button[type="submit"]').click()`);
    await until(
        `document.body.textContent.includes('Dane profilu zostały zapisane.')`,
    );
    await navigate('/settings/profile');
    await until(
        `document.getElementById('first_name')?.value === 'AlicjaRegresja'`,
    );

    // Redeem the last remaining entry through the UI, then confirm it is unavailable.
    const receiptReference = (await state()).lastReference;
    await evaluate(`fetch('/__checkout_test/login-staff', { method: 'POST' })`);
    await navigate('/settings/profile');
    await until(`!!document.getElementById('first_name')`);
    assert.equal(
        await evaluate(
            `!!document.querySelector('aside a[href$="/recepcja/karnety"]')`,
        ),
        true,
    );
    assert.equal(
        await evaluate(`!!document.querySelector('aside a[href$="/admin"]')`),
        false,
    );
    await navigate(`/recepcja/karnety/${receiptReference}`);
    await until(`document.body.textContent.includes('Odlicz jedno wejście')`);
    while ((await state()).latestMembership.balance > 0) {
        const previous = (await state()).latestMembership.balance;
        await pageButton('Odlicz jedno wejście');
        await until(`!!document.querySelector('[role="dialog"]')`);
        await dialogButton('Potwierdź');
        await until(`!document.querySelector('[role="dialog"]')`);
        assert.equal((await state()).latestMembership.balance, previous - 1);
    }
    assert.equal(
        await evaluate(
            `[...document.querySelectorAll('button')].some((button) => button.textContent.includes('Odlicz jedno wejście'))`,
        ),
        false,
    );
    const denied = await evaluate(
        `(async () => (await fetch('/admin/sprzedaz', { headers: { Accept: 'application/json' } })).status)()`,
    );
    assert.equal(denied, 403);

    // A separate administrator HTTP session suspends the still-authenticated browser employee.
    const administratorEntry = await fetch(base + '/');
    const entryCookies = administratorEntry.headers
        .getSetCookie()
        .map((cookie) => cookie.split(';')[0]);
    const entryCsrf = entryCookies.find((cookie) =>
        cookie.startsWith('XSRF-TOKEN='),
    );
    assert.ok(entryCsrf);
    const administrator = await fetch(base + '/__checkout_test/login-admin', {
        method: 'POST',
        redirect: 'manual',
        headers: {
            Cookie: entryCookies.join('; '),
            'X-XSRF-TOKEN': decodeURIComponent(
                entryCsrf.slice('XSRF-TOKEN='.length),
            ),
        },
    });
    assert.equal(
        administrator.status,
        200,
        'Administrator fixture login must succeed',
    );
    const administratorCookie = administrator.headers
        .getSetCookie()
        .map((cookie) => cookie.split(';')[0])
        .join('; ');
    const administratorPage = await fetch(base + '/admin/pracownicy', {
        headers: { Cookie: administratorCookie },
        redirect: 'manual',
    });
    assert.equal(
        administratorPage.status,
        200,
        'Separate administrator session must be authenticated',
    );
    const csrfCookie = administratorPage.headers
        .getSetCookie()
        .find((cookie) => cookie.startsWith('XSRF-TOKEN='));
    assert.ok(csrfCookie, 'Administrator page must issue a CSRF cookie');
    const suspension = await fetch(
        base + '/admin/pracownicy/' + (await state()).staffId + '/dostep',
        {
            method: 'PATCH',
            redirect: 'manual',
            headers: {
                Cookie: administratorCookie,
                'X-XSRF-TOKEN': decodeURIComponent(
                    csrfCookie.split(';')[0].slice('XSRF-TOKEN='.length),
                ),
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({ suspended: true, return_to: 'list' }),
        },
    );
    assert.equal(suspension.status, 302);
    assert.ok(
        suspension.headers.get('location')?.includes('/admin/pracownicy'),
        'Suspension must redirect to the employee index',
    );
    await navigate('/recepcja/karnety');
    await until(
        `document.body.textContent.includes('Nie możesz teraz korzystać z konta')`,
    );
    assert.equal(
        await evaluate(
            `document.body.textContent.includes('Nie możesz teraz korzystać z konta')`,
        ),
        true,
    );
    assert.deepEqual(errors, [], 'Unexpected browser JavaScript exceptions');
    console.log(
        'PASS: checkout, private PDF, timeout, admin delivery history, masked contacts, resend confirmation/cancel, mail failure, own order history, scheduled renewal, rejected payment retry, reception sale, separate activation/redemption, shared-phone staff lookup, own membership pending/scheduled/expired/empty states, protected PDF, admin sales filters, scoped audit/delivery links, administrator metrics, date window, sanitized CMS publication, profile update, final entry, existing-session suspension and desktop/mobile layouts.',
    );
} finally {
    ws?.close();
    chrome.kill('SIGTERM');
    await new Promise((resolve) => chrome.once('exit', resolve));
    await rm(profile, {
        recursive: true,
        force: true,
        maxRetries: 5,
        retryDelay: 100,
    });
}
