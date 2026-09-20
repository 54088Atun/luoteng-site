<#
.SYNOPSIS
    一键启动本地开发环境（PHP API 多进程网关 + Vite）。

.DESCRIPTION
    为什么要它：
      Windows 下 PHP 内置服务器只支持单进程，而 AI 接口是 SSE 长连接，
      流式期间其它请求会全部排队。本脚本用 scripts/dev_api_pool.js 拉起多个
      php -S 子进程并做最少连接分发，对外只暴露一个端口，SSE 与普通请求互不阻塞。

    启动内容：
      - PHP API 网关   http://127.0.0.1:8080   （Vite 的 /api、/uploads 代理目标）
      - Vite 开发服务器 http://127.0.0.1:5173
    两个服务各占一个独立窗口，日志互不干扰，Ctrl+C 可单独结束。

.PARAMETER Stop
    停止本脚本启动的服务（含 php 子进程），不启动任何东西。

.EXAMPLE
    pwsh -File scripts/dev-up.ps1
    pwsh -File scripts/dev-up.ps1 -Workers 6 -ApiPort 8081
    pwsh -File scripts/dev-up.ps1 -Stop
#>
[CmdletBinding()]
param(
    [int]$ApiPort = 8080,
    [int]$Workers = 4,
    [int]$VitePort = 5173,
    [string]$Php = '',
    [switch]$SkipVite,
    [switch]$Stop
)

$ErrorActionPreference = 'Continue'
$Root = Split-Path -Parent $PSScriptRoot
$WorkerBasePort = 18000   # 与 scripts/dev_api_pool.js 保持一致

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
    $candidates += 'D:\php82\php.exe'
    $cmd = Get-Command php -ErrorAction SilentlyContinue
    if ($cmd) { $candidates += $cmd.Source }
    foreach ($c in $candidates) {
        if ($c -and (Test-Path -LiteralPath $c -PathType Leaf)) { return $c }
    }
    return $null
}

function Get-ShellExe {
    $pwsh = Get-Command pwsh -ErrorAction SilentlyContinue
    if ($pwsh) { return $pwsh.Source }
    return (Get-Command powershell).Source
}

# ===========================================================================
# -Stop：结束本脚本启动的服务（含 php 子进程）
# ===========================================================================
if ($Stop) {
    Write-Host ''
    Write-Host '正在停止本地开发服务…' -ForegroundColor Cyan
    $killed = 0

    # 1) API 网关 + Vite
    foreach ($p in @($ApiPort, $VitePort)) {
        foreach ($procId in (Get-ListenerPids -Port $p)) {
            try {
                Stop-Process -Id $procId -Force -ErrorAction Stop
                Write-Host "  已结束端口 $p 上的进程 PID=$procId" -ForegroundColor Green
                $killed++
            }
            catch { Write-Host "  结束 PID=$procId 失败：$($_.Exception.Message)" -ForegroundColor Yellow }
        }
    }

    # 2) php 子进程（父进程被强杀时子进程可能残留）
    $workerEnd = $WorkerBasePort + 31
    for ($p = $WorkerBasePort; $p -le $workerEnd; $p++) {
        foreach ($procId in (Get-ListenerPids -Port $p)) {
            try {
                Stop-Process -Id $procId -Force -ErrorAction Stop
                Write-Host "  已结束残留 php 子进程 PID=$procId（端口 $p）" -ForegroundColor Green
                $killed++
            }
            catch { }
        }
    }

    # 3) 兜底：仍在运行的 dev_api_pool.js 宿主进程
    foreach ($proc in @(Get-CimInstance Win32_Process -Filter "Name='node.exe'" -ErrorAction SilentlyContinue)) {
        if ($proc.CommandLine -like '*dev_api_pool.js*') {
            try {
                Stop-Process -Id $proc.ProcessId -Force -ErrorAction Stop
                Write-Host "  已结束进程池宿主 PID=$($proc.ProcessId)" -ForegroundColor Green
                $killed++
            }
            catch { }
        }
    }

    Write-Host ''
    if ($killed -eq 0) { Write-Host '  没有发现运行中的服务。' -ForegroundColor DarkGray }
    else { Write-Host "  完成，共结束 $killed 个进程。" -ForegroundColor Green }
    Write-Host ''
    exit 0
}

# ===========================================================================
# 启动前检查
# ===========================================================================
Write-Host ''
Write-Host '陆筒工作室 · 本地开发环境一键启动' -ForegroundColor White
Write-Host ''

$phpPath = Resolve-Php -Explicit $Php
if (-not $phpPath) {
    Write-Host '  [失败] 未找到 PHP，可安装 PHP 8.2 或用 -Php 指定路径' -ForegroundColor Red
    exit 1
}
Write-Host "  [PHP ] $phpPath" -ForegroundColor DarkGray

# MySQL：未启动时尝试自动拉起，权限不足则提示手动处理（不阻塞启动）
$svc = Get-Service -Name 'MySQL80' -ErrorAction SilentlyContinue
if ($svc -and $svc.Status -ne 'Running') {
    try {
        Start-Service -Name 'MySQL80' -ErrorAction Stop
        Write-Host '  [DB  ] MySQL80 已自动启动' -ForegroundColor Green
    }
    catch {
        Write-Host '  [警告] MySQL80 未启动，且当前会话无权启动。' -ForegroundColor Yellow
        Write-Host '         请以管理员身份打开 PowerShell 执行：Start-Service MySQL80' -ForegroundColor Yellow
        Write-Host '         涉及数据库的接口（登录、后台、AI 用量记录）会报错。' -ForegroundColor DarkGray
    }
}
elseif ($svc) {
    Write-Host '  [DB  ] MySQL80 运行中' -ForegroundColor DarkGray
}
else {
    Write-Host '  [警告] 未找到 MySQL80 服务。' -ForegroundColor Yellow
}

# 端口占用：网关端口被占用时不清场，避免误杀用户进程
$busy = @()
foreach ($p in @($ApiPort)) {
    if (Get-ListenerPids -Port $p | Where-Object { $_ }) { $busy += $p }
}
if (-not $SkipVite -and (Get-ListenerPids -Port $VitePort | Where-Object { $_ })) { $busy += $VitePort }
for ($i = 0; $i -lt $Workers; $i++) {
    $wp = $WorkerBasePort + $i
    if (Get-ListenerPids -Port $wp | Where-Object { $_ }) { $busy += $wp }
}
if ($busy.Count -gt 0) {
    Write-Host ''
    Write-Host "  [失败] 以下端口已被占用：$($busy -join ', ')" -ForegroundColor Red
    Write-Host '         如果是上次残留，执行： pwsh -File scripts/dev-up.ps1 -Stop' -ForegroundColor Yellow
    Write-Host ''
    exit 1
}

# ===========================================================================
# 启动服务
# ===========================================================================
$shellExe = Get-ShellExe
$nodeExe = (Get-Command node -ErrorAction SilentlyContinue).Source
if (-not $nodeExe) {
    Write-Host '  [失败] 未找到 node，请先安装 Node.js' -ForegroundColor Red
    exit 1
}

$started = @()

# --- API 网关（多 php -S + 最少连接分发）---
$poolArgs = "& '$nodeExe' '$Root\scripts\dev_api_pool.js' --php '$phpPath' --port $ApiPort --workers $Workers"
$poolCmd = "`$Host.UI.RawUI.WindowTitle = 'Luoteng API :$ApiPort'; Set-Location -LiteralPath '$Root'; $poolArgs"
Start-Process -FilePath $shellExe -ArgumentList @('-NoProfile', '-NoExit', '-Command', $poolCmd) | Out-Null
$started += "PHP API 网关  http://127.0.0.1:$ApiPort  （$Workers 个 php 子进程：$WorkerBasePort~$($WorkerBasePort + $Workers - 1)）"

# --- Vite 开发服务器 ---
if (-not $SkipVite) {
    $npmExe = (Get-Command npm.cmd -ErrorAction SilentlyContinue).Source
    if (-not $npmExe) { $npmExe = (Get-Command npm -ErrorAction SilentlyContinue).Source }
    if ($npmExe) {
        $viteCmd = "`$Host.UI.RawUI.WindowTitle = 'Luoteng Vite :$VitePort'; Set-Location -LiteralPath '$Root\frontend'; & '$npmExe' run dev -- --port $VitePort"
        Start-Process -FilePath $shellExe -ArgumentList @('-NoProfile', '-NoExit', '-Command', $viteCmd) | Out-Null
        $started += "Vite 开发服务器 http://127.0.0.1:$VitePort  （/api 与 /uploads 代理到 $ApiPort）"
    }
    else {
        Write-Host '  [警告] 未找到 npm，跳过 Vite 启动' -ForegroundColor Yellow
    }
}

# ===========================================================================
# 等待就绪
# ===========================================================================
Write-Host ''
Write-Host '  正在等待服务就绪…' -ForegroundColor DarkGray

$apiReady = $false
$viteReady = $SkipVite
# Vite 首次冷启动要预构建依赖，可能超过 30s，这里给足 90s
$deadline = (Get-Date).AddSeconds(90)
while ((Get-Date) -lt $deadline -and -not ($apiReady -and $viteReady)) {
    Start-Sleep -Milliseconds 500
    if (-not $apiReady) { $apiReady = Test-TcpPort -Port $ApiPort }
    if (-not $viteReady) { $viteReady = Test-TcpPort -Port $VitePort }
}

Write-Host ''
foreach ($line in $started) { Write-Host "  $line" -ForegroundColor White }
Write-Host ''
if ($apiReady) { Write-Host "  [就绪] API 网关 :$ApiPort" -ForegroundColor Green }
else { Write-Host "  [超时] API 网关 :$ApiPort 未响应，请查看其窗口日志" -ForegroundColor Yellow }
if (-not $SkipVite) {
    if ($viteReady) { Write-Host "  [就绪] Vite     :$VitePort" -ForegroundColor Green }
    else { Write-Host "  [超时] Vite     :$VitePort 未响应，请查看其窗口日志" -ForegroundColor Yellow }
}

Write-Host ''
Write-Host "  打开页面：http://127.0.0.1:$VitePort" -ForegroundColor Cyan
Write-Host '  停止服务：pwsh -File scripts/dev-up.ps1 -Stop' -ForegroundColor DarkGray
Write-Host '  环境体检：pwsh -File scripts/dev-check.ps1' -ForegroundColor DarkGray
Write-Host ''

if ($apiReady) { exit 0 } else { exit 1 }
