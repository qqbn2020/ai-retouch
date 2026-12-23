import http from 'k6/http';
import { hmac, sha256 } from 'k6/crypto';
import { check, sleep } from 'k6';

/**
 * k6 压测：开放平台签名接口。
 * 运行：k6 run -e BASE_URL=http://localhost:8080 -e APP_KEY=ak_xxx -e APP_SECRET=sk_xxx \
 *          benchmark/k6-openapi.js
 */
const BASE_URL = __ENV.BASE_URL || 'http://localhost:8080';
const APP_KEY = __ENV.APP_KEY || '';
const APP_SECRET = __ENV.APP_SECRET || '';

export const options = {
    scenarios: {
        read_api: {
            executor: 'ramping-vus',
            startVUs: 0,
            stages: [
                { duration: '30s', target: 20 },
                { duration: '1m', target: 50 },
                { duration: '30s', target: 0 },
            ],
            gracefulRampDown: '10s',
        },
    },
    thresholds: {
        http_req_failed: ['rate<0.01'],
        http_req_duration: ['p(95)<800', 'p(99)<1500'],
        checks: ['rate>0.99'],
    },
};

function signedHeaders(method, path, payload) {
    const ts = String(Math.floor(Date.now() / 1000));
    const nonce = String(Math.random()).slice(2, 18) + String(Date.now());
    const bodyHash = sha256(payload, 'hex');
    const canonical = [method, path.replace(/^\//, ''), ts, nonce, bodyHash].join('\n');
    const signature = hmac('sha256', APP_SECRET, canonical, 'hex');

    return {
        'X-AIGC-Key': APP_KEY,
        'X-AIGC-Timestamp': ts,
        'X-AIGC-Nonce': nonce,
        'X-AIGC-Signature': signature,
        'Content-Type': 'application/json',
        Accept: 'application/json',
    };
}

export default function () {
    // 读接口：能力字典
    const readPath = '/api/v1/open/v1/capabilities';
    const read = http.get(BASE_URL + readPath, { headers: signedHeaders('GET', readPath, ''), tags: { name: 'capabilities' } });
    check(read, { '能力字典 200': (r) => r.status === 200 });

    // 写接口：创建批次（每 VU 独立 batch name，避免幂等冲突）
    const writePath = '/api/v1/open/v1/batches';
    const body = JSON.stringify({
        name: `压测批次-${__VU}-${__ITER}`,
        capabilities: ['cutout'],
        images: [{ original_path: 'https://oss.example.com/bench.jpg', original_name: 'bench.jpg' }],
    });
    const write = http.post(BASE_URL + writePath, body, { headers: signedHeaders('POST', writePath, body), tags: { name: 'createBatch' } });
    check(write, { '创建批次 2xx': (r) => r.status >= 200 && r.status < 300 });

    sleep(0.5);
}

export function handleSummary(data) {
    return {
        'benchmark/k6-summary.json': JSON.stringify(data, null, 2),
        stdout: `\n压测结果：成功率 ${(1 - data.metrics.http_req_failed.values.rate) * 100}%，p95 ${data.metrics.http_req_duration.values['p(95)']} ms，RPS ${data.metrics.http_reqs.values.rate}\n`,
    };
}
