/**
 * 无依赖并发压测（Node 18+）：直接复用 Node SDK 验证签名链路。
 *
 * 用法：
 *   node benchmark/load-test.mjs --url http://localhost:8080 --key ak_xxx --secret sk_xxx \
 *        --vus 20 --duration 30 --mode read
 *   --mode read  仅能力字典（GET）
 *   --mode mixed 能力字典 + 创建批次（GET + POST）
 */
import { AiRetouchClient } from '../sdk/nodejs/src/index.js';

const args = Object.fromEntries(
  process.argv.slice(2).reduce((acc, cur, i, arr) => {
    if (cur.startsWith('--')) acc.push([cur.slice(2), arr[i + 1]]);
    return acc;
  }, []),
);

const baseUrl = args.url || 'http://localhost:8080';
const appKey = args.key || process.env.APP_KEY || '';
const appSecret = args.secret || process.env.APP_SECRET || '';
const vus = Math.max(1, Number(args.vus || 20));
const duration = Math.max(1, Number(args.duration || 30));
const mode = args.mode || 'read';

if (!appKey || !appSecret) {
  console.error('需要提供 --key 与 --secret（或 APP_KEY / APP_SECRET 环境变量）');
  process.exit(1);
}

const client = new AiRetouchClient(baseUrl, appKey, appSecret, { timeout: 15000 });
const latencies = [];
let success = 0;
let failed = 0;
const errors = new Map();
const deadline = Date.now() + duration * 1000;

async function vu(id) {
  let iter = 0;
  while (Date.now() < deadline) {
    const start = performance.now();
    try {
      await client.capabilities();
      if (mode === 'mixed') {
        await client.createBatch(`压测批次-${id}-${iter}`, ['cutout'], {
          images: [{ original_path: 'https://oss.example.com/bench.jpg', original_name: 'bench.jpg' }],
        });
      }
      success++;
    } catch (e) {
      failed++;
      const key = e.status ? `HTTP ${e.status}` : e.message.slice(0, 80);
      errors.set(key, (errors.get(key) || 0) + 1);
    }
    latencies.push(performance.now() - start);
    iter++;
  }
}

function percentile(p) {
  if (!latencies.length) return 0;
  const sorted = [...latencies].sort((a, b) => a - b);
  return sorted[Math.min(sorted.length - 1, Math.floor(sorted.length * p))];
}

console.log(`压测开始：${vus} VU / ${duration}s / ${mode} / ${baseUrl}`);
await Promise.all(Array.from({ length: vus }, (_, i) => vu(i + 1)));

const total = success + failed;
const elapsed = (duration || 1);
console.log('\n===== 压测结果 =====');
console.log(`请求数        : ${total}`);
console.log(`成功 / 失败   : ${success} / ${failed}`);
console.log(`成功率        : ${total ? ((success / total) * 100).toFixed(2) : '0.00'}%`);
console.log(`吞吐 (RPS)    : ${(total / elapsed).toFixed(1)}`);
console.log(`延迟 p50/p95/p99 : ${percentile(0.5).toFixed(0)} / ${percentile(0.95).toFixed(0)} / ${percentile(0.99).toFixed(0)} ms`);
if (errors.size) {
  console.log('错误分布      :');
  for (const [k, v] of errors) console.log(`  ${k}: ${v}`);
}
console.log('\n验收建议：成功率 > 99%，p95 < 800ms，p99 < 1500ms，且队列积压不持续增长。');
