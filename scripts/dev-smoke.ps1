<#
  dev-smoke.ps1 —— 本地开发链路端到端自检（陆筒工作室）

  作用：一条命令确认「PHP API 池 → Vite 代理 → 浏览器入口」整条链路真的通。
        与 dev-check.ps1 的分工：
          dev-check.ps1  静态体检（装了什么、服务起没起、文件在不在），不发起业务请求
          dev-smoke.ps1  动态联调（真实 HTTP 请求走一遍代理链路），确认端口与代理行为正确

  用法：
    # 已用 dev-up.ps1 启动好环境，只做探测
    pwsh -File scripts\dev-smoke.ps1

    # 由本脚本自己拉起环境、探测完自动清理（不污染终端，适合 CI / 一次性验证）
    pwsh -File scripts\dev-smoke.ps1 -Start

    # 自定义
    pwsh -File scripts\dev-smoke.ps1 -Start -ApiPort 8080 -VitePort 5173 -Workers 4 -Php D:\php82\php.exe

  退出码：0 = 全部通过；1 = 存在失败项。
#>
[CmdletBinding()]
param(
  [int]$ApiPort = 8080,
  [int]$VitePort = 5173,
  [int]$Workers = 4,
  [string]$Php = '',
  [switch]$Start,
  [int]$TimeoutSec = 120
)

$ErrorActionPreference = 'Continue'
$repoRoot = Split-Path -Parent $PSScriptRoot
$frontend = Join-Path $repoRoot 'frontend'

$pass = 0; $fail = 0
function Ok([string]$m)   { Write-Host "  [通过] $m" -ForegroundColor Green; $script:pass++ }
function Bad([string]$m)  { Write-Host "  [失败] $m" -ForegroundColor Red;   $script:fail++ }
function Warn([string]$m) { Write-Host "  [警告] $m" -ForegroundColor Yellow }
function Head([string]$m) { Write-Host "`n$m" -ForegroundColor Cyan }

function Resolve-Php {
  param([string]$Explicit)
  if ($Explicit -and (Test-Path $Explicit)) { return $Explicit }
  if ($env:LUOTENG_PHP -and (Test-Path $env:LUOTENG_PHP)) { return $env:LUOTENG_PHP }
  foreach ($c in @('D:\php82\php.exe', 'D:\php\php.exe')) { if (Test-Path $c) { return $c } }
  $cmd = Get-Command php -ErrorAction SilentlyContinue
  if ($cmd) { return $cmd.Source }
  return ''
}

function Test-Tcp([string]$h, [int]$p, [int]$ms = 800) {
  $c = New-Object System.Net.Sockets.TcpClient
  try {
    $iar = $c.BeginConnect($h, $p, $null, $null)
    if (-not $iar.AsyncWaitHandle.WaitOne($ms)) { $c.Close(); return $false }
    $c.EndConnect($iar); $c.Close(); return $true
  } catch { try { $c.Close() } catch {}; return $false }
}

function Get-Http([string]$url) {
  try {
    $r = Invoke-WebRequest -Uri $url -Method GET -TimeoutSec 20 -UseBasicParsing
    return [pscustomobject]@{ Ok = $true; Status = [int]$r.StatusCode; Ct = [string]$r.Headers['Content-Type']; Len = $r.RawContentLength }
  } catch {
    $resp = $_.Exception.Response
    if ($resp) { return [pscustomobject]@{ Ok = $true; Status = [int]$resp.StatusCode; Ct = [string]$resp.Headers['Content-Type']; Len = 0 } }
    return [pscustomobject]@{ Ok = $false; Status = 0; Ct = ''; Len = 0; Err = $_.Exception.Message }
  }
}

Head "本地链路自检 · API :$ApiPort · Vite :$VitePort"

$started = @()
if ($Start) {
  $phpExe = Resolve-Php $Php
  if (-not $phpExe) { Bad '找不到 php 可执行文件，请用 -Php 指定'; exit 1 }

  foreach ($port in @($ApiPort, $VitePort)) {
    if (Test-Tcp '127.0.0.1' $port 300) { Bad "端口 $port 已被占用，先执行 scripts\dev-up.ps1 -Stop 或换端口"; exit 1 }
  }

  $poolLog = Join-Path $env:TEMP 'luoteng-pool.log'
  $viteLog = Join-Path $env:TEMP 'luoteng-vite.log'
  Head '拉起服务'
  $pool = Start-Process -FilePath 'node' `
    -ArgumentList @('scripts/dev_api_pool.js', '--php', $phpExe, '--port', "$ApiPort", '--workers', "$Workers", '--quiet') `
    -WorkingDirectory $repoRoot -PassThru -WindowStyle Hidden `
    -RedirectStandardOutput "$poolLog.out" -RedirectStandardError "$poolLog.err"
  $started += $pool
  Write-Host "  PHP 池 pid=$($pool.Id)  日志 $poolLog.err"

  $vite = Start-Process -FilePath 'cmd.exe' -ArgumentList @('/c', 'npm run dev') `
    -WorkingDirectory $frontend -PassThru -WindowStyle Hidden `
    -RedirectStandardOutput "$viteLog.out" -RedirectStandardError "$viteLog.err"
  $started += $vite
  Write-Host "  Vite  pid=$($vite.Id)  日志 $viteLog.err"
}

try {
  Head '等待端口就绪'
  $deadline = (Get-Date).AddSeconds($TimeoutSec)
  $apiOk = $false; $v4 = $false; $v6 = $false
  while ((Get-Date) -lt $deadline) {
    if (-not $apiOk) { $apiOk = Test-Tcp '127.0.0.1' $ApiPort 500 }
    if (-not $v4)    { $v4 = Test-Tcp '127.0.0.1' $VitePort 500 }
    if (-not $v6)    { $v6 = Test-Tcp '::1' $VitePort 500 }
    if ($apiOk -and $v4 -and $v6) { break }
    Start-Sleep -Milliseconds 1000
  }
  if ($apiOk) { Ok "API 池 :$ApiPort 已监听" } else { Bad "API 池 :$ApiPort 未就绪（耗时 $TimeoutSec s）" }
  if ($v4)    { Ok "Vite :$VitePort 已监听（IPv4）" } else { Bad "Vite :$VitePort IPv4 未监听" }
  if ($v6)    { Ok "Vite :$VitePort 已监听（IPv6）" } else { Warn "Vite :$VitePort IPv6 未监听（不影响 127.0.0.1，但 localhost 可能解析到 ::1 而失败）" }

  if (-not ($apiOk -and $v4)) { Head '结论'; Write-Host "  通过 $pass · 失败 $fail"; exit 1 }

  Head '直连 PHP 池'
  $r = Get-Http "http://127.0.0.1:$ApiPort/robots.txt"
  if ($r.Ok -and $r.Status -eq 200) { Ok "robots.txt 200（$($r.Ct)）" } else { Bad "robots.txt 异常：$($r.Status) $($r.Err)" }

  $r = Get-Http "http://127.0.0.1:$ApiPort/api/chatbot_stream.php"
  if ($r.Ok -and $r.Ct -like 'text/event-stream*') { Ok "chatbot_stream.php 返回 $($r.Ct)" }
  elseif ($r.Ok) { Warn "chatbot_stream.php 返回 $($r.Status) $($r.Ct)（非 event-stream，检查会话/鉴权分支）" }
  else { Bad "chatbot_stream.php 请求失败：$($r.Err)" }

  Head "经 Vite 代理 :$VitePort"
  $r = Get-Http "http://127.0.0.1:$VitePort/"
  if ($r.Ok -and $r.Status -eq 200) { Ok "首页 200（len=$($r.Len)）" } else { Bad "首页异常：$($r.Status) $($r.Err)" }

  $r = Get-Http "http://127.0.0.1:$VitePort/robots.txt"
  if ($r.Ok -and $r.Status -eq 200) { Ok "静态回落 /robots.txt 200" }
  else { Warn "/robots.txt $($r.Status)（若 public 下无该文件属正常）" }

  $r = Get-Http "http://127.0.0.1:$VitePort/api/chatbot_stream.php"
  if ($r.Ok -and $r.Ct -like 'text/event-stream*') { Ok "代理 /api → SSE 头透传正确（$($r.Ct)）" }
  elseif ($r.Ok) { Bad "代理 /api 未透传 event-stream：$($r.Status) $($r.Ct)" }
  else { Bad "代理 /api 请求失败：$($r.Err)" }

  $r = Get-Http "http://127.0.0.1:$VitePort/api/ai-proxy.php"
  if ($r.Ok -and @(200, 401, 403) -contains $r.Status) { Ok "代理 /api/ai-proxy.php 链路通（$($r.Status)，未登录 401 属预期）" }
  elseif ($r.Ok) { Warn "代理 /api/ai-proxy.php 返回 $($r.Status)" }
  else { Bad "代理 /api/ai-proxy.php 失败：$($r.Err)" }

  $r = Get-Http "http://localhost:$VitePort/"
  if ($r.Ok -and $r.Status -eq 200) { Ok 'localhost 入口可访问（浏览器地址栏可用）' }
  else { Warn "localhost:$VitePort 不可访问（$($r.Err)），请改用 127.0.0.1" }

  Head '结论'
  Write-Host "  通过 $pass · 失败 $fail"
  if ($fail -eq 0) { Write-Host '  链路正常，可直接开发调试。' -ForegroundColor Green } else { Write-Host '  存在失败项，请按上方提示排查。' -ForegroundColor Red }
}
finally {
  if ($Start -and $started.Count -gt 0) {
    Head '清理（-Start 模式）'
    foreach ($pr in $started) {
      if ($pr -and -not $pr.HasExited) { & taskkill.exe /T /F /PID $pr.Id 2>&1 | Out-Null }
    }
    Start-Sleep -Seconds 2
    $left = Get-NetTCPConnection -State Listen -ErrorAction SilentlyContinue |
      Where-Object { $_.LocalPort -in $ApiPort, $VitePort } 
    if ($left) { Warn "仍有监听：$($left.LocalPort -join ',')" } else { Write-Host '  已清理完毕' }
  }
}

if ($fail -gt 0) { exit 1 } else { exit 0 }
