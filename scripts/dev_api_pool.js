#!/usr/bin/env node
'use strict';

/**
 * 本地开发专用：PHP 内置服务器多进程池 + 最少连接网关
 * ---------------------------------------------------------------------------
 * 为什么需要它
 *   PHP 内置服务器（php -S）在 Windows 上不支持多 worker：
 *   启动时会输出 "forking is not supported on this platform"，
 *   单进程一次只能处理一个请求。而 AI 接口是 SSE 长连接（一次可跑 10~30s），
 *   流式期间其它 /api 与 /uploads 请求会全部排队，
 *   本地联调、截图、录屏都会被卡住。
 *
 * 解决方案
 *   启动 N 个 php -S 子进程（各自独立单线程），
 *   前面挂一个最小 HTTP 网关做「最少连接」分发，对外只暴露一个端口。
 *   响应体直接管道透传、不做缓冲，SSE 分帧事件可实时抵达浏览器。
 *
 * 用法
 *   node scripts/dev_api_pool.js [--port 8080] [--workers 4] [--php D:\php82\php.exe]
 *
 * 说明
 *   - 仅用于本地开发，生产环境走 宝塔 + Nginx + PHP-FPM，不使用本脚本。
 *   - 所有子进程共享同一份 PHP session 文件目录，会话在 worker 之间通用。
 *   - Ctrl+C 会一并结束所有 php 子进程。
 */

const http = require('http');
const net = require('net');
const path = require('path');
const { spawn } = require('child_process');

const ROOT = path.resolve(__dirname, '..');

/** 透传时需要剔除的逐跳（hop-by-hop）头 */
const HOP_BY_HOP = new Set([
  'connection',
  'keep-alive',
  'proxy-authenticate',
  'proxy-authorization',
  'te',
  'trailer',
  'transfer-encoding',
  'upgrade',
]);

function usage() {
  process.stdout.write(
    [
      '用法: node scripts/dev_api_pool.js [选项]',
      '',
      '  --port <n>    网关对外监听端口（默认 8080，与 vite.config.js 代理目标一致）',
      '  --workers <n> php -S 子进程数量（默认 4）',
      '  --php <path>  php 可执行文件路径（默认取环境变量 LUOTENG_PHP，否则用 PATH 上的 php）',
      '  --quiet       不打印每个请求的转发日志',
      '  -h, --help    显示本帮助',
      '',
    ].join('\n')
  );
}

function parseArgs(argv) {
  const out = {
    port: 8080,
    workers: 4,
    php: process.env.LUOTENG_PHP || 'php',
    quiet: false,
  };
  for (let i = 0; i < argv.length; i += 1) {
    const a = argv[i];
    if (a === '--port') out.port = parseInt(argv[(i += 1)], 10);
    else if (a === '--workers') out.workers = parseInt(argv[(i += 1)], 10);
    else if (a === '--php') out.php = argv[(i += 1)];
    else if (a === '--quiet') out.quiet = true;
    else if (a === '-h' || a === '--help') {
      usage();
      process.exit(0);
    } else {
      process.stderr.write(`未知参数: ${a}\n`);
      usage();
      process.exit(2);
    }
  }
  if (!Number.isInteger(out.port) || out.port < 1 || out.port > 65535) {
    process.stderr.write('--port 必须是 1~65535 的整数\n');
    process.exit(2);
  }
  if (!Number.isInteger(out.workers) || out.workers < 1 || out.workers > 32) {
    process.stderr.write('--workers 必须是 1~32 的整数\n');
    process.exit(2);
  }
  return out;
}

const opts = parseArgs(process.argv.slice(2));
let shuttingDown = false;

// ---------------------------------------------------------------------------
// php -S 子进程池
// ---------------------------------------------------------------------------

/** 每个 worker 用一个固定高位端口，避免与网关端口冲突 */
const WORKER_BASE_PORT = 18000;

/**
 * 创建 worker 描述对象并拉起子进程；子进程意外退出时自动原地重启。
 * @param {number} index 池内序号
 * @returns {{index:number, port:number, inflight:number, ready:boolean, child:import('child_process').ChildProcess|null}}
 */
function createWorker(index) {
  const worker = {
    index,
    port: WORKER_BASE_PORT + index,
    inflight: 0,
    ready: false,
    child: null,
  };
  spawnInto(worker);
  return worker;
}

function spawnInto(worker) {
  const child = spawn(opts.php, ['-S', `127.0.0.1:${worker.port}`, '-t', ROOT], {
    cwd: ROOT,
    stdio: ['ignore', 'ignore', 'pipe'],
    windowsHide: true,
  });

  child.stderr.on('data', (buf) => {
    const text = String(buf).trim();
    // php -S 把访问日志写到 stderr；"forking is not supported" 是预期提示，不必打扰用户
    if (!text || text.includes('forking is not supported')) return;
    if (!opts.quiet) process.stderr.write(`[worker:${worker.port}] ${text}\n`);
  });

  child.on('error', (err) => {
    process.stderr.write(
      `[worker:${worker.port}] 无法启动 php（${opts.php}）：${err.message}\n` +
        '请确认 php 在 PATH 上，或用 --php 指定绝对路径（例如 --php D:\\php82\\php.exe）\n'
    );
    process.exit(1);
  });

  child.on('exit', (code) => {
    worker.ready = false;
    if (shuttingDown) return;
    process.stderr.write(`[worker:${worker.port}] 子进程退出（code=${code}），500ms 后重启\n`);
    setTimeout(() => {
      if (!shuttingDown) spawnInto(worker);
    }, 500);
  });

  worker.child = child;
}

/** 轮询 TCP 连接，等待 worker 进入可服务状态 */
function waitReady(worker, timeoutMs = 10000) {
  const deadline = Date.now() + timeoutMs;
  return new Promise((resolve) => {
    const attempt = () => {
      const sock = net.connect(worker.port, '127.0.0.1');
      sock.once('connect', () => {
        sock.destroy();
        worker.ready = true;
        resolve(true);
      });
      sock.once('error', () => {
        sock.destroy();
        if (Date.now() > deadline) return resolve(false);
        setTimeout(attempt, 120);
      });
    };
    attempt();
  });
}

// ---------------------------------------------------------------------------
// 网关：最少连接分发 + 流式透传
// ---------------------------------------------------------------------------

/** 关闭持久连接，避免长连接把请求固定到同一个 worker */
const upstreamAgent = new http.Agent({ keepAlive: false, maxSockets: Infinity });

let cursor = 0;

/** 选出当前在途请求最少的 worker；同分时轮询，保证冷启动均匀分摊 */
function pickWorker() {
  let best = null;
  for (let i = 0; i < workers.length; i += 1) {
    const w = workers[(cursor + i) % workers.length];
    if (!w.ready) continue;
    if (!best || w.inflight < best.inflight) best = w;
  }
  if (best) cursor = (best.index + 1) % workers.length;
  return best;
}

function filterHeaders(headers) {
  const out = {};
  for (const [key, value] of Object.entries(headers)) {
    if (!HOP_BY_HOP.has(key.toLowerCase())) out[key] = value;
  }
  return out;
}

const gateway = http.createServer((req, res) => {
  const worker = pickWorker();
  if (!worker) {
    res.writeHead(503, { 'Content-Type': 'application/json; charset=utf-8' });
    res.end(JSON.stringify({ ok: false, msg: 'PHP worker 尚未就绪，请稍后重试' }));
    return;
  }

  worker.inflight += 1;

  const remote = (req.socket.remoteAddress || '').replace(/^::ffff:/, '');
  const headers = filterHeaders(req.headers);
  headers.host = `127.0.0.1:${worker.port}`;
  headers['x-forwarded-for'] = headers['x-forwarded-for']
    ? `${headers['x-forwarded-for']}, ${remote}`
    : remote;
  headers['x-real-ip'] = remote;

  const upstream = http.request(
    { host: '127.0.0.1', port: worker.port, method: req.method, path: req.url, headers, agent: upstreamAgent },
    (upstreamRes) => {
      res.writeHead(upstreamRes.statusCode || 502, filterHeaders(upstreamRes.headers));
      // SSE / 大响应：直接管道，不做缓冲，分帧事件实时抵达浏览器
      upstreamRes.pipe(res);
      upstreamRes.on('error', () => res.destroy());
      res.on('close', () => upstreamRes.destroy());
      if (!opts.quiet) {
        process.stdout.write(
          `[pool] ${req.method} ${req.url} -> worker:${worker.port} ${upstreamRes.statusCode}\n`
        );
      }
    }
  );

  upstream.on('error', (err) => {
    if (!res.headersSent) {
      res.writeHead(502, { 'Content-Type': 'application/json; charset=utf-8' });
      res.end(JSON.stringify({ ok: false, msg: `上游 PHP 连接失败：${err.message}` }));
    } else {
      res.destroy();
    }
  });

  // 客户端（浏览器）提前断开时，及时释放上游连接与在途计数
  res.on('close', () => {
    upstream.destroy();
    worker.inflight = Math.max(0, worker.inflight - 1);
  });

  req.pipe(upstream);
});

// SSE 长连接场景：禁用各类超时，否则流会被网关主动掐断
gateway.requestTimeout = 0;
gateway.headersTimeout = 0;
gateway.keepAliveTimeout = 0;
gateway.timeout = 0;

// ---------------------------------------------------------------------------
// 启停
// ---------------------------------------------------------------------------

const workers = [];
for (let i = 0; i < opts.workers; i += 1) workers.push(createWorker(i));

function shutdown(signal) {
  if (shuttingDown) return;
  shuttingDown = true;
  process.stdout.write(`\n[pool] 收到 ${signal}，正在结束 ${workers.length} 个 php 子进程…\n`);
  for (const w of workers) {
    if (w.child && !w.child.killed) w.child.kill();
  }
  setTimeout(() => process.exit(0), 200);
}

process.on('SIGINT', () => shutdown('SIGINT'));
process.on('SIGTERM', () => shutdown('SIGTERM'));

(async () => {
  const results = await Promise.all(workers.map((w) => waitReady(w)));
  const readyCount = results.filter(Boolean).length;
  if (readyCount === 0) {
    process.stderr.write('[pool] 没有任何 php worker 就绪，退出。\n');
    shutdown('startup-failure');
    return;
  }
  if (readyCount < workers.length) {
    process.stderr.write(`[pool] 警告：仅 ${readyCount}/${workers.length} 个 worker 就绪。\n`);
  }
  process.stdout.write(
    [
      `[pool] PHP API 网关已就绪：http://127.0.0.1:${opts.port}`,
      `[pool] php 子进程：${workers.map((w) => w.port).join(', ')}（最少连接分发）`,
      `[pool] 项目根目录：${ROOT}`,
      '',
    ].join('\n')
  );
})();

gateway.listen(opts.port, '127.0.0.1');
