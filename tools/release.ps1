# 发布脚本：同步 version.json → 打标签 → 创建 GitHub Release → 上传安装包
#
# 用法（在仓库根目录执行）：
#   powershell -ExecutionPolicy Bypass -File tools\release.ps1
#   powershell -ExecutionPolicy Bypass -File tools\release.ps1 -NotesFile notes.txt
#
# 前置条件：
#   1. 已修改 config/version.php 的 version（例如 1.0.0 -> 1.0.1）
#   2. dist/ 下已放好 finally-blog-install-<version>.tar.gz
#   3. Token 来源（二选一）：
#        - 环境变量 GITHUB_TOKEN
#        - 文件 %USERPROFILE%\.config\github\finally-blog.token
#
# 脚本会：更新 version.json → 提交推送 → 打标签 → 建 Release → 上传附件
# 不会把 token 写进仓库。

param(
    [string]$Notes = '',
    [string]$NotesFile = '',
    [string]$Repo = 'pjaxcn/finally-blog',
    [switch]$SkipTagPush
)

[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12 -bor [Net.SecurityProtocolType]::Tls11
$ErrorActionPreference = 'Stop'

$root  = Split-Path -Parent $PSScriptRoot
$git   = 'C:\Program Files\Git\cmd\git.exe'
if (-not (Test-Path $git)) { $git = 'git' }

# 调用 git 并吞掉 stderr，避免 PowerShell 把进度信息当成异常
function Invoke-Git {
    param([Parameter(ValueFromRemainingArguments = $true)][string[]]$GitArgs)

    $prev = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    $out  = & $git @GitArgs 2>&1
    $code = $LASTEXITCODE
    $ErrorActionPreference = $prev

    if ($code -ne 0) {
        throw ('git ' + ($GitArgs -join ' ') + " 失败：`n" + (($out | Out-String).Trim()))
    }

    return ($out | Out-String).Trim()
}

# ---------- 版本号 ----------
$verFile = Join-Path $root 'config\version.php'
$match   = Select-String -Path $verFile -Pattern "'version'\s*=>\s*'([^']+)'" | Select-Object -First 1
if (-not $match) { throw "读不到版本号：$verFile" }
$ver = $match.Matches[0].Groups[1].Value
$tag = "v$ver"

Write-Host "版本：$ver   标签：$tag" -ForegroundColor Cyan

# ---------- 更新 version.json ----------
$versionJson = Join-Path $root 'version.json'
$existing    = $null
if (Test-Path $versionJson) {
    try { $existing = Get-Content $versionJson -Raw -Encoding UTF8 | ConvertFrom-Json } catch { $existing = $null }
}

$text = ''
if ($NotesFile -and (Test-Path $NotesFile)) {
    $text = Get-Content $NotesFile -Raw -Encoding UTF8
}
elseif ($Notes) {
    $text = $Notes
}

if ($text) {
    $changelog = $text -split "`r?`n" | ForEach-Object { $_.Trim() } |
        Where-Object { $_ } | ForEach-Object { $_ -replace '^[-*]\s*', '' }
}
elseif ($existing -and $existing.changelog) {
    $changelog = @($existing.changelog)
}
else {
    $changelog = @()
}

$payload = [ordered]@{
    name        = 'finally-blog'
    version     = $ver
    released_at = (Get-Date -Format 'yyyy-MM-dd')
    repo        = "https://github.com/$Repo"
    release_url = "https://github.com/$Repo/releases/latest"
    changelog   = @($changelog)
}

$json = $payload | ConvertTo-Json -Depth 5
[IO.File]::WriteAllText($versionJson, $json.Replace("`r`n", "`n") + "`n", (New-Object System.Text.UTF8Encoding($false)))
Write-Host 'version.json 已更新' -ForegroundColor Green

# ---------- 提交并推送 ----------
Invoke-Git add version.json | Out-Null

$dirty = Invoke-Git status --porcelain version.json
if ($dirty) {
    try { Invoke-Git commit -q -m "chore: 发布 v$ver（同步 version.json）" | Out-Null }
    catch { Write-Host "提交跳过：$($_.Exception.Message)" -ForegroundColor Yellow }
}

try { Invoke-Git push origin main | Out-Null; Write-Host 'version.json 已推送' -ForegroundColor Green }
catch { Write-Host "推送失败（稍后手动 push）：$($_.Exception.Message)" -ForegroundColor Yellow }

# ---------- Token ----------
$token = $env:GITHUB_TOKEN
if (-not $token) {
    $tokenFile = Join-Path $env:USERPROFILE '.config\github\finally-blog.token'
    if (Test-Path $tokenFile) { $token = (Get-Content $tokenFile -Raw).Trim() }
}
if (-not $token) { throw '缺少 GitHub Token：设置环境变量 GITHUB_TOKEN，或放到 %USERPROFILE%\.config\github\finally-blog.token' }

$headers = @{
    Authorization = "Bearer $token"
    'User-Agent'  = 'finally-blog-release'
    Accept        = 'application/vnd.github+json'
}

# ---------- 安装包 ----------
$pkg = Join-Path $root "dist\finally-blog-install-$ver.tar.gz"
if (-not (Test-Path $pkg)) { throw "安装包不存在：$pkg（先打包）" }
Write-Host ("安装包：" + [math]::Round((Get-Item $pkg).Length / 1KB, 0) + " KB")

# ---------- 打标签 ----------
if (-not $SkipTagPush) {
    $exists = Invoke-Git tag -l $tag
    if (-not $exists) {
        Invoke-Git tag -a $tag -m "Finally Blog $ver" | Out-Null
        Invoke-Git push origin $tag | Out-Null
        Write-Host "已创建并推送标签 $tag" -ForegroundColor Green
    }
    else {
        Write-Host "标签 $tag 已存在，跳过"
    }
}

# ---------- 创建 Release ----------
$body = if ($text) { $text } else { "Finally Blog $ver" }
$relPayload = @{
    tag_name    = $tag
    name        = "Finally Blog $ver"
    body        = $body
    draft       = $false
    prerelease  = $false
    make_latest = 'true'
} | ConvertTo-Json -Depth 6

$release = $null
try {
    $release = Invoke-RestMethod -Method Post -Uri "https://api.github.com/repos/$Repo/releases" `
        -Headers $headers -Body ([Text.Encoding]::UTF8.GetBytes($relPayload)) `
        -ContentType 'application/json; charset=utf-8' -TimeoutSec 60
    Write-Host "Release 已创建（id=$($release.id)）" -ForegroundColor Green
}
catch {
    Write-Host "创建失败，尝试复用已有 Release：$($_.Exception.Message)" -ForegroundColor Yellow
    $release = Invoke-RestMethod -Uri "https://api.github.com/repos/$Repo/releases/tags/$tag" -Headers $headers -TimeoutSec 30
}

# ---------- 上传附件 ----------
$assetName = "finally-blog-install-$ver.tar.gz"
$already   = $release.assets | Where-Object { $_.name -eq $assetName }

if ($already) {
    Write-Host "附件已存在，跳过上传（如需替换请先在网页删除）" -ForegroundColor Yellow
}
else {
    $bytes = [IO.File]::ReadAllBytes($pkg)
    $asset = Invoke-RestMethod -Method Post `
        -Uri "https://uploads.github.com/repos/$Repo/releases/$($release.id)/assets?name=$assetName" `
        -Headers $headers -ContentType 'application/gzip' -Body $bytes -TimeoutSec 600
    Write-Host "附件已上传：$($asset.name)（$($asset.size) 字节）" -ForegroundColor Green
}

# ---------- 结果 ----------
$final = Invoke-RestMethod -Uri "https://api.github.com/repos/$Repo/releases/tags/$tag" -Headers $headers -TimeoutSec 30
Write-Host ""
Write-Host "Release 页面：$($final.html_url)"
foreach ($a in $final.assets) {
    Write-Host "下载地址：$($a.browser_download_url)"
}
Write-Host "后台「程序更新」点检查，即可看到 v$ver" -ForegroundColor Cyan
