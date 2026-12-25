// Evaluates a service worker compiled without Workbox against stubs of the service worker globals, installs it,
// then dispatches the given requests and prints what became of them as JSON.
//
// Usage: node run_without_workbox.mjs <worker.js> '<requests as JSON>' [--without-install]
// Each request is {"name", "url", "mode", "destination", "online"}, with an optional "method" ("GET" by default)
// and an optional "preload": "response" when the navigation preload of the request gives a response, "error"
// when it fails. With "--without-install", the requests are dispatched to a worker that was never installed.
// The URLs the worker fetched while handling a request are listed in its "fetched".
//
// The stubs follow the specification where it matters here: "respondWith()" stops the propagation of the fetch
// event, so the listeners registered after the one answering are not called, and calling it twice throws.
// "preloadResponse" is a promise resolved with undefined when there is no navigation preload, resolved with the
// preloaded response when there is one, and rejected with a TypeError when the preload fails.
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const [, , workerPath, requestsJson, option] = process.argv;

let online = true;
let skippedWaiting = false;
const network = [];
const stores = new Map();
const listeners = new Map();

class Response {
  constructor(body, { status = 200, type = 'basic' } = {}) {
    this.body = body;
    this.status = status;
    this.type = type;
  }

  static error() {
    return new Response(null, { status: 0, type: 'error' });
  }
}

class Request {
  constructor(input, init = {}) {
    const from = typeof input === 'string' ? { url: input } : input;
    this.url = from.url;
    this.method = init.method ?? from.method ?? 'GET';
    this.mode = init.mode ?? from.mode ?? 'cors';
    this.destination = init.destination ?? from.destination ?? '';
    this.cache = init.cache ?? from.cache ?? 'default';
  }
}

async function fetch(input) {
  const request = typeof input === 'string' ? new Request(input) : input;
  network.push({ url: request.url, cache: request.cache });
  if (!online) {
    throw new TypeError('Failed to fetch');
  }

  return new Response(`network ${request.url}`);
}

const caches = {
  async open(name) {
    if (!stores.has(name)) {
      stores.set(name, new Map());
    }
    const store = stores.get(name);

    return {
      async addAll(requests) {
        const urls = requests.map((request) => request.url);
        if (new Set(urls).size !== urls.length) {
          throw new DOMException('Duplicate requests', 'InvalidStateError');
        }
        await Promise.all(requests.map((request) => fetch(request)));
        for (const url of urls) {
          store.set(url, new Response(`cached ${url}`));
        }
      },
      async match(url) {
        return store.get(url);
      },
    };
  },
  async match(url, { cacheName } = {}) {
    const names = cacheName === undefined ? [...stores.keys()] : [cacheName];
    for (const name of names) {
      const response = stores.get(name)?.get(url);
      if (response !== undefined) {
        return response;
      }
    }

    return undefined;
  },
};

const self = {
  addEventListener(type, listener) {
    if (!listeners.has(type)) {
      listeners.set(type, []);
    }
    listeners.get(type).push(listener);
  },
  async skipWaiting() {
    skippedWaiting = true;
  },
  clients: {
    async claim() {},
  },
};

function dispatch(type, event) {
  let stopped = false;
  event.stopImmediatePropagation = () => {
    stopped = true;
  };
  for (const listener of listeners.get(type) ?? []) {
    listener(event);
    if (stopped) {
      break;
    }
  }
}

vm.runInContext(readFileSync(workerPath, 'utf8'), vm.createContext({ self, caches, fetch, Request, Response, console }));

// The service worker source of the application is appended after the rules: its fetch listener comes last.
let reachedApplication = false;
self.addEventListener('fetch', () => {
  reachedApplication = true;
});

if (option !== '--without-install') {
  const installing = [];
  dispatch('install', { waitUntil: (promise) => installing.push(promise) });
  await Promise.all(installing);
}
const result = {
  install: {
    caches: Object.fromEntries([...stores].map(([name, store]) => [name, [...store.keys()]])),
    fetched: network.splice(0),
    skippedWaiting,
  },
  requests: {},
};

/**
 * The "preloadResponse" of a fetch event. A failed preload is marked as handled, so that a listener never reading
 * it does not end the run with an unhandled rejection: the listener still gets the rejection when it awaits it.
 */
function preloadResponse(url, preload) {
  if (preload === 'response') {
    return Promise.resolve(new Response(`preload ${url}`));
  }
  if (preload === 'error') {
    const failed = Promise.reject(new TypeError('Navigation preload failed'));
    failed.catch(() => {});

    return failed;
  }

  return Promise.resolve(undefined);
}

for (const { name, url, mode, destination, online: isOnline, method = 'GET', preload } of JSON.parse(requestsJson)) {
  online = isOnline;
  reachedApplication = false;
  let response;
  const event = {
    request: new Request(url, { method, mode, destination }),
    preloadResponse: preloadResponse(url, preload),
    respondWith(promise) {
      if (response !== undefined) {
        throw new DOMException('respondWith() was already called', 'InvalidStateError');
      }
      response = Promise.resolve(promise);
      this.stopImmediatePropagation();
    },
    waitUntil() {},
  };
  dispatch('fetch', event);
  const answer = response === undefined ? null : await response;
  result.requests[name] = {
    answered: answer !== null,
    body: answer?.body ?? null,
    type: answer?.type ?? null,
    reachedApplication,
    fetched: network.splice(0).map((request) => request.url),
  };
}

process.stdout.write(JSON.stringify(result));
