<#
.SYNOPSIS
    本地开发环境体检（只读，不启动任何服务）。

.DESCRIPTION
    一次性检查：PHP 版本与必需扩展、Node/npm/git、MySQL 服务与本地测试库连通性、
    开发端口占用、关键配置与依赖是否就位，最后给出可执行的修复建议。

.EXAMPLE
    pwsh -File scripts/dev-check.ps1
    pwsh -File scripts/dev-check.ps1 -Php D:\php82\php.exe
#>
[CmdletBinding()]
param(
    [string]$Php = ''
)

$ErrorActionPreference = 'Continue'
$Root = Split-Path -Parent $PSScriptRoot

$script:OkCount = 0
$script:WarnCount = 0
$script:FailCount = 0

function Write-Item {
    param([string]$Status, [string]$Label, [string]$Detail = '')
    switch ($Status) {
        'OK'   { $color = 'Green';  $script:OkCount++ }
        'WARN' { $color = 'Yellow'; $script:WarnCount++ }
        'FAIL' { $color = 'Red';    $script:FailCount++ }
        default { $color = 'DarkGray' }
    }
    $tag = $Status.PadRight(4)
    if ([string]::IsNullOrWhiteSpace($Detail)) {
        Write-Host ("  [$tag] $Label") -ForegroundColor $color
    }
    else {
        Write-Host ("  [$tag] $Label") -ForegroundColor $color -NoNewline
        Write-Host ("  $Detail") -ForegroundColor DarkGray
    }
}

function Write-Section {
    param([string]$Title)
    Write-Host ''
    Write-Host $Title -ForegroundColor Cyan
}

function Test-TcpPort {
    param([int]$Port, [int]$TimeoutMs = 500)
    $client = New-Object System.Net.Sockets.TcpClient
    try {
        $iar = $client.BeginConnect('127.0.0.1', $Port, $null, $null)
        if (-not $iar.AsyncWaitHandle.WaitOne($TimeoutMs)) { return $false }
        $client.EndConnect($iar)
        return $true
    }
    catch { return $false }
    finally { $client.Close() }
}

function Get-ListenerPids {
    param([int]$Port)
    $pids = @()
    try {
        $pids = @(Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction Stop |
                Select-Object -ExpandProperty OwningProcess -Unique)
    }
    catch { }
    if ($pids.Count -eq 0) {
        $pattern = ":$Port\s+\S+\s+LISTENING\s+(\d+)"
        $pids = @(netstat -ano | Select-String -Pattern $pattern |
                ForEach-Object { [int]$_.Matches[0].Groups[1].Value } | Sort-Object -Unique)
    }
    return $pids
}

function Resolve-Php {
    param([string]$Explicit)
    $candidates = @()
    if ($Explicit) { $candidates += $Explicit }
    if ($env:LUOTENG_PHP) { $candidates += $env:LUOTENG_PHP }
    $candidates += 'D:\php82\php.exe'   # 对齐线上的 PHP 8.2
    $cmd = Get-Command php -ErrorAction SilentlyContinue
    if ($cmd) { $candidates += $cmd.Source }
    $candidates += 'D:\php\php.exe'
    foreach ($c in $candidates) {
        if ($c -and (Test-Path -LiteralPath $c -PathType Leaf)) { return $c }
    }
    return $null
}

Write-Host ''
Write-Host '陆筒工作室 · 本地开发环境体检' -ForegroundColor White
Write-Host "项目根目录：$Root" -ForegroundColor DarkGray

# ---------------------------------------------------------------------------
Write-Section '① PHP'
# ---------------------------------------------------------------------------
$phpPath = Resolve-Php -Explicit $Php
$phpProbe = $null
if (-not $phpPath) {
    Write-Item FAIL 'PHP 可执行文件' '未找到，请安装 PHP 8.2 或用 -Php 指定路径'
}
else {
    $version = (& $phpPath -r 'echo PHP_VERSION;' 2>$null)
    Write-Item OK 'PHP 可执行文件' $phpPath
    if ($version -like '8.2.*') {
        Write-Item OK "PHP 版本 $version" '与线上 8.2 一致'
    }
    else {
        Write-Item WARN "PHP 版本 $version" '与线上 8.2 不一致，可能有行为差异'
    }

    $probeFile = Join-Path $PSScriptRoot 'dev_env_probe.php'
    if (Test-Path -LiteralPath $probeFile) {
        $raw = (& $phpPath $probeFile 2>&1 | Out-String)
        try { $phpProbe = $raw | ConvertFrom-Json }
        catch { Write-Item WARN '环境探针' '输出无法解析为 JSON' }
    }

    if ($phpProbe) {
        if ($phpProbe.missing.Count -eq 0) {
            Write-Item OK '必需扩展齐全' ($phpProbe.extensions.PSObject.Properties.Name -join ', ')
        }
        else {
            Write-Item FAIL '缺少扩展' ($phpProbe.missing -join ', ')
        }
        if ($phpProbe.php_ini) {
            Write-Item INFO "php.ini：$($phpProbe.php_ini)"
        }
    }
}

# ---------------------------------------------------------------------------
Write-Section '② 前端运行时'
# ---------------------------------------------------------------------------
foreach ($tool in @('node', 'npm', 'git')) {
    $c = Get-Command $tool -ErrorAction SilentlyContinue
    if (-not $c) { Write-Item FAIL $tool '未安装或不在 PATH 上'; continue }
    $v = (& $c.Source --version 2>$null | Select-Object -First 1)
    Write-Item OK "$tool $v" $c.Source
}

# ---------------------------------------------------------------------------
Write-Section '③ MySQL 与本地测试库'
# ---------------------------------------------------------------------------
$svc = Get-Service -Name 'MySQL80' -ErrorAction SilentlyContinue
if (-not $svc) {
    Write-Item FAIL 'MySQL80 服务' '未安装该服务'
}
elseif ($svc.Status -eq 'Running') {
    Write-Item OK 'MySQL80 服务' '运行中'
}
else {
    Write-Item FAIL "MySQL80 服务 $($svc.Status)" '需以管理员身份执行：Start-Service MySQL80'
}

if (Test-TcpPort -Port 3306) {
    Write-Item OK '端口 3306 可连接'
}
else {
    Write-Item FAIL '端口 3306 不可连接' 'MySQL 未启动'
}

if ($phpProbe -and $phpProbe.db) {
    $db = $phpProbe.db
    if (-not $db.configured) {
        Write-Item WARN '本地测试库配置' '缺少 config/db_config.php'
    }
    elseif ($db.ok) {
        Write-Item OK "测试库连通 $($db.target)" "MySQL $($db.server)，已建表 $($db.tables) 张"
    }
    else {
        Write-Item FAIL "测试库连接失败 $($db.target)" $db.error
    }
}

# ---------------------------------------------------------------------------
Write-Section '④ 开发端口'
# ---------------------------------------------------------------------------
foreach ($p in @(8080, 5173, 8282)) {
    $pids = Get-ListenerPids -Port $p
    $meaning = switch ($p) {
        8080 { 'PHP API 网关' }
        5173 { 'Vite 开发服务器' }
        8282 { 'Workerman WebSocket' }
    }
    if ($pids.Count -eq 0) {
        Write-Item INFO "端口 $p 空闲" $meaning
    }
    else {
        Write-Item WARN "端口 $p 已被占用" "$meaning，占用进程 PID=$($pids -join ',')"
    }
}

# ---------------------------------------------------------------------------
Write-Section '⑤ 关键文件与依赖'
# ---------------------------------------------------------------------------
if ($phpProbe) {
    foreach ($prop in $phpProbe.files.PSObject.Properties) {
        $f = $prop.Value
        $name = $prop.Name
        if ($f.exists) { Write-Item OK "$name 存在" $f.desc }
        elseif ($name -like 'frontend/dist*') { Write-Item INFO "$name 不存在" '本地开发无需构建产物' }
        else { Write-Item WARN "$name 不存在" $f.desc }
    }
}

# ---------------------------------------------------------------------------
Write-Host ''
Write-Host '体检结论' -ForegroundColor Cyan
$summaryColor = if ($script:FailCount -gt 0) { 'Red' } elseif ($script:WarnCount -gt 0) { 'Yellow' } else { 'Green' }
Write-Host ("  通过 {0} · 警告 {1} · 失败 {2}" -f $script:OkCount, $script:WarnCount, $script:FailCount) -ForegroundColor $summaryColor

if ($script:FailCount -gt 0) {
    Write-Host ''
    Write-Host '  下一步：' -ForegroundColor DarkGray
    Write-Host '    1. 以管理员身份打开 PowerShell，执行 Start-Service MySQL80' -ForegroundColor DarkGray
    Write-Host '    2. 重新运行本脚本确认全绿' -ForegroundColor DarkGray
    Write-Host '    3. 执行 pwsh -File scripts/dev-up.ps1 一键启动' -ForegroundColor DarkGray
}
else {
    Write-Host '  执行 pwsh -File scripts/dev-up.ps1 一键启动开发环境' -ForegroundColor DarkGray
}
Write-Host ''

exit $(if ($script:FailCount -gt 0) { 1 } else { 0 })
