/**
 * Load test pilot Buka Jalan (E08-d, Blueprint §16): 100 virtual users di STAGING.
 * Target usulan (ukur, jangan klaim): p95 baca < 500 ms, p95 mutasi < 1 s, error < 1%.
 * Email eksternal tidak termasuk (outbox terjadwal, bukan di jalur request).
 *
 *   php artisan loadtest:prepare 100 --output=/tmp/lt.csv     (di server staging)
 *   k6 run -e BASE_URL=https://staging.<domain> -e SESSIONS=/tmp/lt.csv loadtest/k6-pilot.js
 *   php artisan loadtest:prepare --revoke && rm /tmp/lt.csv    (setelah selesai)
 *
 * Lihat docs/runbooks/load-test.md.
 */
import http from "k6/http";
import { check, sleep } from "k6";
import { SharedArray } from "k6/data";
import exec from "k6/execution";

const BASE = __ENV.BASE_URL || "http://localhost:3000";
const COOKIE = __ENV.COOKIE_NAME || "__Host-bj_sid";
const PATHS = ["career", "skill", "business", "access", "social_project"];

const sessions = new SharedArray("sessions", () =>
  open(__ENV.SESSIONS || "./sessions.csv")
    .trim()
    .split("\n")
    .slice(1)
    .map((line) => {
      const [token, passport] = line.trim().split(",");
      return { token, passport };
    }),
);

export const options = {
  scenarios: {
    publik: { executor: "ramping-vus", exec: "publik", startVUs: 0, stages: [{ duration: "1m", target: 40 }, { duration: "3m", target: 40 }, { duration: "30s", target: 0 }] },
    paspor: { executor: "ramping-vus", exec: "paspor", startVUs: 0, stages: [{ duration: "1m", target: 50 }, { duration: "3m", target: 50 }, { duration: "30s", target: 0 }] },
    mutasi: { executor: "ramping-vus", exec: "mutasi", startVUs: 0, stages: [{ duration: "1m", target: 10 }, { duration: "3m", target: 10 }, { duration: "30s", target: 0 }] },
  },
  thresholds: {
    "http_req_duration{kind:read}": ["p(95)<500"],
    "http_req_duration{kind:mutation}": ["p(95)<1000"],
    http_req_failed: ["rate<0.01"],
  },
};

function session() {
  return sessions[exec.vu.idInTest % sessions.length];
}

function authHeaders(s, extra = {}) {
  return { Cookie: `${COOKIE}=${s.token}`, ...extra };
}

export function publik() {
  for (const path of ["/", "/buka-jalan/00", "/tentang"]) {
    const res = http.get(`${BASE}${path}`, { tags: { kind: "read", name: path } });
    check(res, { "publik 200": (r) => r.status === 200 });
  }
  sleep(1);
}

export function paspor() {
  const s = session();
  const page = http.get(`${BASE}/buka-jalan/paspor`, { headers: authHeaders(s), tags: { kind: "read", name: "/buka-jalan/paspor" } });
  check(page, { "paspor 200": (r) => r.status === 200 });
  const api = http.get(`${BASE}/api/bff/me/passports/${s.passport}`, { headers: authHeaders(s), tags: { kind: "read", name: "bff passport" } });
  check(api, { "bff paspor 200": (r) => r.status === 200 });
  sleep(1);
}

export function mutasi() {
  const s = session();
  const res = http.put(
    `${BASE}/api/bff/me/passports/${s.passport}/path`,
    JSON.stringify({ selected_path: PATHS[Math.floor(Math.random() * PATHS.length)] }),
    {
      headers: authHeaders(s, {
        "Content-Type": "application/json",
        Origin: BASE, // BFF mewajibkan bukti same-origin (CSRF)
        "Idempotency-Key": `${exec.vu.idInTest}-${exec.scenario.iterationInTest}-${Date.now()}`,
      }),
      tags: { kind: "mutation", name: "bff select path" },
    },
  );
  check(res, { "mutasi 2xx": (r) => r.status >= 200 && r.status < 300 });
  sleep(2);
}
