const fs = require('fs');
const path = require('path');

// 基于脚本所在目录定位仓库路径，仓库克隆到任意目录均可直接运行
const REPO_ROOT = path.resolve(__dirname, '..');
const API_DIR = path.join(REPO_ROOT, 'api');
const OUTPUT = path.join(REPO_ROOT, 'output', 'API接口文档.md');

function walk(dir, prefix = '') {
  const items = [];
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) {
      items.push(...walk(full, path.posix.join(prefix, entry.name)));
    } else if (entry.name.endsWith('.php')) {
      items.push({ full, route: path.posix.join(prefix, entry.name) });
    }
  }
  return items;
}

function inferMethods(content) {
  const methods = new Set();
  if (/\$_SERVER\['REQUEST_METHOD'\]/.test(content)) {
    if (/===\s*['"]GET['"]/.test(content)) methods.add('GET');
    if (/===\s*['"]POST['"]/.test(content)) methods.add('POST');
    if (/===\s*['"]PUT['"]/.test(content)) methods.add('PUT');
    if (/===\s*['"]DELETE['"]/.test(content)) methods.add('DELETE');
  } else {
    if (/\$_GET/.test(content)) methods.add('GET');
    if (/\$_POST|get_post\(\)/.test(content)) methods.add('POST');
  }
  if (methods.size === 0) methods.add('GET');
  return Array.from(methods);
}

function inferAuth(content) {
  const auth = [];
  if (/require_super_admin\(\)/.test(content)) auth.push('super_admin');
  else if (/require_admin\(\)/.test(content)) auth.push('admin');
  else if (/require_backend\(\)/.test(content)) auth.push('backend(observer+)');
  if (/verify_csrf\(\)/.test(content)) auth.push('CSRF');
  if (/ratelimit\(/.test(content)) auth.push('RateLimit');
  return auth.length ? auth.join(' / ') : 'public';
}

function extractTopComment(content) {
  const m = content.match(/\/\*\*([\s\S]*?)\*\//);
  if (!m) return '';
  return m[1]
    .split('\n')
    .map(l => l.replace(/^\s*\*\s?/, '').trim())
    .filter(l => l && !l.startsWith('@'))
    .join(' ')
    .replace(/\s+/g, ' ')
    .slice(0, 200);
}

function extractParams(content) {
  const params = new Set();
  const getters = [
    /\$_GET\['([^']+)'\]/g,
    /\$_POST\['([^']+)'\]/g,
    /\$data\['([^']+)'\]/g,
    /\$data\["([^"]+)"\]/g,
  ];
  for (const re of getters) {
    let mm;
    while ((mm = re.exec(content)) !== null) {
      params.add(mm[1]);
    }
  }
  return Array.from(params).slice(0, 20);
}

const files = walk(API_DIR);
const rows = files.map(({ full, route }) => {
  const content = fs.readFileSync(full, 'utf-8');
  return {
    route: '/api/' + route.replace(/\.php$/, ''),
    methods: inferMethods(content),
    auth: inferAuth(content),
    desc: extractTopComment(content) || route,
    params: extractParams(content),
    file: route
  };
}).sort((a, b) => a.route.localeCompare(b.route));

const lines = [
  '# luoteng.top API 接口文档',
  '',
  '> 自动生成于 ' + new Date().toLocaleString('zh-CN') + '，共 ' + rows.length + ' 个接口。',
  '> 基础路径：`/api`，响应格式逐步统一为 `{ success, data, message }`，旧格式保留 `ok/msg`。',
  '',
  '## 目录',
  '',
  '- [公共接口](#公共接口)',
  '- [需登录](#需登录)',
  '- [管理后台](#管理后台)',
  '- [麻将子系统](#麻将子系统)',
  '',
  '## 公共接口',
  '',
  '| 接口 | 方法 | 参数 | 说明 |',
  '| --- | --- | --- | --- |',
];

function pushTable(rows, authFilter) {
  const filtered = rows.filter(r => authFilter(r.auth));
  for (const r of filtered) {
    const params = r.params.length ? '`' + r.params.join('`, `') + '`' : '-';
    lines.push(`| \`${r.route}\` | ${r.methods.join(', ')} | ${params} | ${r.desc} |`);
  }
  if (filtered.length === 0) lines.push('| - | - | - | 暂无 |');
}

pushTable(rows, auth => auth === 'public');
lines.push('');
lines.push('## 需登录');
lines.push('');
lines.push('| 接口 | 方法 | 权限 | 参数 | 说明 |');
lines.push('| --- | --- | --- | --- | --- |');
const loggedIn = rows.filter(r => r.auth !== 'public' && !r.auth.includes('admin') && !r.auth.includes('backend'));
for (const r of loggedIn) {
  const params = r.params.length ? '`' + r.params.join('`, `') + '`' : '-';
  lines.push(`| \`${r.route}\` | ${r.methods.join(', ')} | ${r.auth} | ${params} | ${r.desc} |`);
}
if (loggedIn.length === 0) lines.push('| - | - | - | - | 暂无 |');

lines.push('');
lines.push('## 管理后台');
lines.push('');
lines.push('| 接口 | 方法 | 权限 | 参数 | 说明 |');
lines.push('| --- | --- | --- | --- | --- |');
const admin = rows.filter(r => r.auth.includes('admin') || r.auth.includes('backend'));
for (const r of admin) {
  const params = r.params.length ? '`' + r.params.join('`, `') + '`' : '-';
  lines.push(`| \`${r.route}\` | ${r.methods.join(', ')} | ${r.auth} | ${params} | ${r.desc} |`);
}
if (admin.length === 0) lines.push('| - | - | - | - | 暂无 |');

lines.push('');
lines.push('## 麻将子系统');
lines.push('');
lines.push('| 接口 | 方法 | 权限 | 参数 | 说明 |');
lines.push('| --- | --- | --- | --- | --- |');
const mj = rows.filter(r => r.route.startsWith('/api/mj/'));
for (const r of mj) {
  const params = r.params.length ? '`' + r.params.join('`, `') + '`' : '-';
  lines.push(`| \`${r.route}\` | ${r.methods.join(', ')} | ${r.auth} | ${params} | ${r.desc} |`);
}
if (mj.length === 0) lines.push('| - | - | - | - | 暂无 |');

lines.push('');
lines.push('## 通用约定');
lines.push('');
lines.push('- 所有写接口需携带 `Content-Type: application/json`。');
lines.push('- 管理员操作需同时满足登录态 + `X-CSRF-Token` Header（文件上传除外）。');
lines.push('- 麻将子系统额外使用 `Authorization: Bearer <mj_jwt>`。');
lines.push('- 文件上传使用 `multipart/form-data`，字段中携带 `csrf_token`。');
lines.push('');

fs.writeFileSync(OUTPUT, lines.join('\n'), 'utf-8');
console.log('API docs written to', OUTPUT);
