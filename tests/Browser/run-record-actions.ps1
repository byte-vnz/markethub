
param([switch]$ScreenReader)

$ErrorActionPreference='Stop'
$qa = (Resolve-Path tests/Browser).Path
$env:MARKETHUB_RECORD_ACTIONS_RUN = [Guid]::NewGuid().ToString('N')
$runtime = (New-Item -ItemType Directory ".qa/record-actions/$env:MARKETHUB_RECORD_ACTIONS_RUN").FullName
New-Item -ItemType Directory -Path "$runtime/storage/framework/sessions","$runtime/storage/framework/views","$runtime/storage/logs","$runtime/storage/app/public" -Force | Out-Null
if (!(Test-Path -LiteralPath "$runtime/fixture.sqlite")) {
New-Item -ItemType File -Path "$runtime/fixture.sqlite" | Out-Null
$key = [Convert]::ToBase64String([System.Security.Cryptography.RandomNumberGenerator]::GetBytes(32))
$secret = [Convert]::ToHexString([System.Security.Cryptography.RandomNumberGenerator]::GetBytes(20))
@"
APP_ENV=testing
APP_DEBUG=false
APP_KEY=base64:$key
APP_URL=http://127.0.0.1:18895
DB_CONNECTION=sqlite
DB_DATABASE="$($runtime.Replace('\','/'))/fixture.sqlite"
CACHE_DRIVER=array
SESSION_DRIVER=file
QUEUE_CONNECTION=sync
DEMO_PASSWORD=$secret
"@ | Set-Content -LiteralPath "$runtime/.env" -Encoding utf8NoBOM
$env:APP_CONFIG_CACHE="$runtime/preview-no-cache.php"
$php='C:/xampp/php/php.exe'
& $php "$qa/record-actions-preview.php"
if ($LASTEXITCODE -or !(Test-Path -LiteralPath "$runtime/ready")) { throw 'Failed to create browser fixture' }
}
if (!(Test-Path -LiteralPath "$runtime/ready")) { throw 'The isolated browser fixture setup is incomplete' }
$php='C:/xampp/php/php.exe'
$env:APP_CONFIG_CACHE="$runtime/preview-no-cache.php"
if (Get-NetTCPConnection -LocalPort 18895,18897 -State Listen -ErrorAction SilentlyContinue) { throw 'Browser fixture port is occupied' }
$preview = Start-Process -FilePath $php -ArgumentList @('-S','127.0.0.1:18895','-t','public',"$qa/record-actions-preview.php") -WindowStyle Hidden -PassThru -RedirectStandardError "$runtime/php.log"
$chrome = $null
try {
    $chromeOptions = @('--disable-crash-reporter','--disable-gpu','--remote-debugging-port=18897','--remote-debugging-address=127.0.0.1',"--user-data-dir=$runtime/chrome",'--disable-background-networking','--disable-component-update','--disable-sync','--no-first-run','--host-resolver-rules="MAP * ~NOTFOUND, EXCLUDE 127.0.0.1"','about:blank')
    if ($ScreenReader) {
        if (Get-Process nvda,Narrator -ErrorAction SilentlyContinue) { throw 'Close the active screen reader before running the isolated NVDA test' }
        $chrome = Start-Process -FilePath 'C:/Program Files/Google/Chrome/Application/chrome.exe' -ArgumentList $chromeOptions -PassThru -RedirectStandardError "$runtime/browser.log"
        $env:MARKETHUB_RECORD_ACTIONS_SCREEN_READER = '1'
    } else {
        $chrome = Start-Process -FilePath 'C:/Program Files/Google/Chrome/Application/chrome.exe' -ArgumentList (@('--headless=new') + $chromeOptions) -WindowStyle Hidden -PassThru -RedirectStandardError "$runtime/browser.log"
    }
    for ($trial=0; $trial -lt 32; $trial++) {
        try { $null = Invoke-RestMethod 'http://127.0.0.1:18897/json/version' -TimeoutSec 1; break } catch { Start-Sleep -Milliseconds 250 }
    }
    node tests/Browser/record-actions.mjs
    if ($LASTEXITCODE) { throw 'Browser verification failed' }
    if (!$ScreenReader) {
        & $php "$qa/record-actions-preview.php" --verify-reconciliation
        if ($LASTEXITCODE -or !(Test-Path -LiteralPath "$runtime/reconciled")) { throw 'Reconciliation verification failed' }
    }
} finally {
    Remove-Item Env:MARKETHUB_RECORD_ACTIONS_SCREEN_READER, Env:MARKETHUB_RECORD_ACTIONS_RUN -ErrorAction SilentlyContinue
    if ($chrome -and !$chrome.HasExited) { Stop-Process -InputObject $chrome }
    if (!$preview.HasExited) { Stop-Process -InputObject $preview }
}
