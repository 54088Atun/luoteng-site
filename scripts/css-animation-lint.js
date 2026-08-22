/**
 * css-animation-lint.js
 * CSS 动画质量检查：扫描站点 CSS，拦截三类性能问题
 *   1. transition: all —— 会导致非关键属性也参与过渡
 *   2. transition 列表中出现布局属性（width/height/margin/padding/top/left/right/bottom）—— 每帧触发重排
 *   3. @keyframes 中动画布局属性 —— 同上
 *
 * 用法：node scripts/css-animation-lint.js [文件...]
 * 不带参数时扫描默认清单（style.css / games common / games games）。
 * 退出码：0 = 通过，1 = 存在问题。
 */
const fs = require('fs');
const path = require('path');

const ROOT = path.join(__dirname, '..');
const DEFAULT_FILES = [
    'css/style.css',
    'pages/games/css/common.css',
    'pages/games/css/games.css',
];

const LAYOUT_PROPS = /(?:^|,|\s)(width|height|margin|padding|top|left|right|bottom|font-size)\s*:/;

const files = process.argv.slice(2).length
    ? process.argv.slice(2)
    : DEFAULT_FILES;

let failed = false;

function lineOf(css, offset) {
    return css.slice(0, offset).split('\n').length;
}

function lintFile(rel) {
    const abs = path.join(ROOT, rel);
    if (!fs.existsSync(abs)) {
        console.log(`[跳过] ${rel}（不存在）`);
        return;
    }
    const css = fs.readFileSync(abs, 'utf8');
    const issues = [];

    // 1. transition: all
    css.replace(/transition\s*:\s*all\b/gi, (m, off) => {
        issues.push(`L${lineOf(css, off)}: transition: all（应显式列出属性）`);
    });

    // 2. transition 值里出现布局属性
    css.replace(/transition\s*:\s*([^;{}]+);/gi, (m, val, off) => {
        // 去掉 var(...) 里的内容，避免误报（变量名里可能含 "top" 等字样）
        const cleaned = val.replace(/var\([^)]*\)/g, '');
        if (LAYOUT_PROPS.test(cleaned)) {
            issues.push(`L${lineOf(css, off)}: transition 包含布局属性 → ${val.trim().slice(0, 60)}`);
        }
    });

    // 3. @keyframes 内动画布局属性（粗检：帧块内的属性声明）
    const frameRe = /@keyframes\s+([\w-]+)\s*\{([^}]*)\}/g;
    let fm;
    while ((fm = frameRe.exec(css))) {
        const body = fm[2];
        if (LAYOUT_PROPS.test(body)) {
            issues.push(`L${lineOf(css, fm.index)}: @keyframes ${fm[1]} 动画布局属性`);
        }
    }

    if (issues.length) {
        failed = true;
        console.log(`\n[问题] ${rel}（${issues.length} 处）`);
        issues.forEach((i) => console.log('  - ' + i));
    } else {
        console.log(`[通过] ${rel}`);
    }
}

console.log('CSS 动画 lint 开始\n');
files.forEach(lintFile);
console.log(failed ? '\n存在待修复问题，请按行号排查。' : '\n全部通过 ✓');
process.exit(failed ? 1 : 0);
