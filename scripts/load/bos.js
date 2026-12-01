// Insight BOS — load test (phase 11). Run against the TEST site, never production.
//
//   1. On the test site (Laravel Toolkit → Artisan):  bos:load-users 30 --password=<a long password>
//      It prints LIST_ID and CHANNEL_ID.
//   2. On your computer (k6: https://grafana.com/docs/k6/latest/set-up/install-k6/):
//      k6 run -e BASE_URL=https://test.insightpromedia.com -e PASSWORD=<same> -e LIST_ID=<n> -e CHANNEL_ID=<n> scripts/load/bos.js
//   3. Afterwards:  bos:load-users --remove
//   4. Write p95 and the error rate into docs/DEPLOY.md («اختبار الحمل»).
//
// What it simulates for 10 minutes: 30 people, each with the chat open (polled every 4 s, the fastest rate) while
// they work: open the dashboard, the task list, My Work and a task, create a task now and then, comment on it.
// Target (thresholds): 95% of requests under 1 s, no failed requests.
//
// Logins are spread out (work: minutes 0–2, chat: minutes 2–4, 15 a minute): the login page allows 20 a minute per IP address.

import http from 'k6/http';
import { check, sleep } from 'k6';
import { Trend } from 'k6/metrics';

const BASE = (__ENV.BASE_URL || 'https://test.insightpromedia.com').replace(/\/$/, '');
const PASSWORD = __ENV.PASSWORD;
const LIST_ID = Number(__ENV.LIST_ID || 0);
const CHANNEL_ID = Number(__ENV.CHANNEL_ID || 0);
const USERS = Number(__ENV.USERS || 30);
const DURATION = __ENV.DURATION || '10m';

const pageTime = new Trend('bos_page_ms', true);
const pollTime = new Trend('bos_chat_poll_ms', true);
const writeTime = new Trend('bos_write_ms', true);

export const options = {
    scenarios: {
        // Each person working in the system…
        work: { executor: 'ramping-vus', exec: 'work', startVUs: 0, stages: [{ duration: '2m', target: USERS }, { duration: DURATION, target: USERS }], gracefulRampDown: '10s' },
        // …with the chat open in another tab (the same accounts; logs in after the work scenario has).
        chat: { executor: 'ramping-vus', exec: 'chat', startVUs: 0, startTime: '2m', stages: [{ duration: '2m', target: USERS }, { duration: DURATION, target: USERS }], gracefulRampDown: '10s' },
    },
    thresholds: {
        http_req_duration: ['p(95)<1000'],
        http_req_failed: ['rate==0'],
        bos_page_ms: ['p(95)<1000'],
        bos_chat_poll_ms: ['p(95)<300'],
    },
};

export function setup() {
    if (!PASSWORD || !LIST_ID || !CHANNEL_ID) {
        throw new Error('Set PASSWORD, LIST_ID and CHANNEL_ID (printed by bos:load-users).');
    }
    if (BASE.includes('bos.insightpromedia.com')) {
        throw new Error('Not on production.');
    }
}

// ---------------------------------------------------------------- session per virtual user

const state = { version: null, loggedIn: false, tasks: [], lastId: 0, since: null };

function xsrf() {
    const jar = http.cookieJar();
    const c = jar.cookiesForURL(BASE + '/')['XSRF-TOKEN'];
    return c && c.length ? decodeURIComponent(c[0]) : '';
}

function readVersion(body) {
    const m = /"version":"([^"]*)"/.exec(body || '') || /&quot;version&quot;:&quot;([^&]*)&quot;/.exec(body || '');
    return m ? m[1] : null;
}

function login(user) {
    const page = http.get(`${BASE}/login`, { tags: { name: 'GET /login' } });
    state.version = readVersion(page.body);
    const res = http.post(`${BASE}/login`, JSON.stringify({ email: user, password: PASSWORD, remember: false }), {
        headers: { 'Content-Type': 'application/json', Accept: 'text/html, application/xhtml+xml', 'X-Inertia': 'true', 'X-Inertia-Version': state.version || '', 'X-XSRF-TOKEN': xsrf(), 'X-Requested-With': 'XMLHttpRequest' },
        redirects: 0,
        tags: { name: 'POST /login' },
    });
    const ok = check(res, { 'login redirects': (r) => r.status === 302 || r.status === 303, 'not back to login': (r) => !(r.headers.Location || '').endsWith('/login') });
    state.loggedIn = ok;
    return ok;
}

function inertia(path, name) {
    const headers = { 'X-Inertia': 'true', 'X-Inertia-Version': state.version || '', 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html, application/xhtml+xml' };
    let res = http.get(`${BASE}${path}`, { headers, tags: { name } });
    if (res.status === 409) {
        // A new build was deployed mid-test: take the new version and go again.
        state.version = readVersion(http.get(`${BASE}${path}`).body);
        res = http.get(`${BASE}${path}`, { headers: { ...headers, 'X-Inertia-Version': state.version || '' }, tags: { name } });
    }
    pageTime.add(res.timings.duration);
    check(res, { [`${name} 200`]: (r) => r.status === 200 });
    return res;
}

function write(method, path, payload, name) {
    const res = http.request(method, `${BASE}${path}`, JSON.stringify(payload), {
        headers: { 'Content-Type': 'application/json', 'X-Inertia': 'true', 'X-Inertia-Version': state.version || '', 'X-XSRF-TOKEN': xsrf(), 'X-Requested-With': 'XMLHttpRequest', Referer: `${BASE}/tasks` },
        redirects: 0,
        tags: { name },
    });
    writeTime.add(res.timings.duration);
    check(res, { [`${name} ok`]: (r) => r.status === 302 || r.status === 303 || r.status === 200 });
    return res;
}

const doc = (text) => JSON.stringify({ type: 'doc', content: [{ type: 'paragraph', content: [{ type: 'text', text }] }] });

// ---------------------------------------------------------------- scenarios

export function work() {
    const user = `load${((__VU - 1) % USERS) + 1}@load.test`;
    if (!state.loggedIn && !login(user)) {
        sleep(5);
        return;
    }
    inertia('/dashboard', 'dashboard');
    sleep(2 + Math.random() * 3);
    const list = inertia('/tasks', 'tasks');
    sleep(2 + Math.random() * 3);
    inertia('/my-work', 'my-work');
    sleep(2 + Math.random() * 3);

    // About one loop in three: a new task, then a comment on it.
    if (Math.random() < 0.35) {
        write('POST', '/tasks', { title: `اختبار حمل ${__VU}-${__ITER}`, task_list_id: LIST_ID }, 'create task');
        try {
            const props = JSON.parse(list.body).props;
            state.tasks = (props.tasks || []).map((t) => t.id).slice(0, 20);
        } catch (e) { /* page body not JSON (redirect) */ }
    }
    if (state.tasks.length) {
        const id = state.tasks[Math.floor(Math.random() * state.tasks.length)];
        inertia(`/tasks/${id}`, 'task');
        sleep(1 + Math.random() * 2);
        if (Math.random() < 0.5) {
            write('POST', `/tasks/${id}/comments`, { body: doc(`تعليق اختبار ${__ITER}`) }, 'comment');
        }
    }
    sleep(3 + Math.random() * 5);
}

export function chat() {
    const user = `load${((__VU - 1) % USERS) + 1}@load.test`;
    if (!state.loggedIn) {
        if (!login(user)) {
            sleep(5);
            return;
        }
        state.since = new Date().toISOString();
    }
    const res = http.get(`${BASE}/chat/${CHANNEL_ID}/poll?after=${state.lastId}&since=${encodeURIComponent(state.since)}&read=0`, {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        tags: { name: 'chat poll' },
    });
    pollTime.add(res.timings.duration);
    if (check(res, { 'chat poll 200': (r) => r.status === 200 })) {
        const d = res.json();
        state.since = d.now;
        for (const m of d.messages || []) state.lastId = Math.max(state.lastId, m.id);
    }
    sleep(4); // the fastest rate the chat uses (it slows to 10 and 20 s when quiet)
}
