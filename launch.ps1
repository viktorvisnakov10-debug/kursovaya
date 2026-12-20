param([switch]$NoBrowser)

$ErrorActionPreference = 'Stop'
$site = $PSScriptRoot
$address = 'http://127.0.0.1:8097/'
$runtime = Join-Path $site '.runtime'
if (!(Test-Path "$runtime/php/php.exe")) {
  $runtime = [IO.Path]::GetFullPath("$site/../../../Лабораторный/Курсовая работа/Сайт/.runtime")
}
$mysql = Join-Path $runtime 'mysql'
$php = Join-Path $runtime 'php/php.exe'
$client = Join-Path $mysql 'bin/mysql.exe'
$server = Join-Path $mysql 'bin/mysqld.exe'
$local = Join-Path $site '.local'
$data = Join-Path $local 'mysql-data'

try {
    $running = Invoke-RestMethod ($address + 'health.php') -TimeoutSec 1
} catch {
    $running = $null
}
if ($running -eq 'ok') {
    if (-not $NoBrowser) { Start-Process $address }
    return
}
if (-not (Test-Path -LiteralPath $php) -or -not (Test-Path -LiteralPath $server)) {
    throw 'В папке .runtime нужны переносимые PHP с pdo_mysql и MySQL. Для запуска также можно использовать Docker.'
}

New-Item -ItemType Directory -Path $local -Force | Out-Null
$settingsPath = Join-Path $local 'local-credentials.json'
if (-not (Test-Path -LiteralPath $settingsPath)) {
    $random = [Security.Cryptography.RandomNumberGenerator]::Create()
    try {
        $settings = @{ }
        foreach ($name in 'root','database') {
            $bytes = New-Object byte[] 24
            $random.GetBytes($bytes)
            $settings[$name] = ([BitConverter]::ToString($bytes)).Replace('-', '').ToLowerInvariant()
        }
        $settings | ConvertTo-Json | Set-Content -LiteralPath $settingsPath -Encoding ASCII
    } finally { $random.Dispose() }
}
$settings = Get-Content -Raw -LiteralPath $settingsPath | ConvertFrom-Json
# Windows-версия MySQL некорректно определяет свой путь в папках с кириллицей.
$drive = 90..68 | ForEach-Object { "$([char]$_):" } | Where-Object {
    -not (Test-Path ($_ + '\'))
} | Select-Object -First 1
if (-not $drive) { throw 'Для запуска MySQL нужна свободная буква диска.' }
$dataDrive=90..68 | ForEach-Object { "$([char]$_):" } | Where-Object { $_ -ne $drive -and !(Test-Path ($_ + '\')) } | Select-Object -First 1
if (!$dataDrive) { throw "Нужны две свободные буквы диска." }
& subst.exe $drive $runtime
if ($LASTEXITCODE -ne 0) { throw 'Не удалось создать временный путь для MySQL.' }
$dbProcess = $null
try {
    & subst.exe $dataDrive $local
    if ($LASTEXITCODE -ne 0) { throw "Путь к данным MySQL недоступен." }
    $mounted=$true
    $mysql = "$drive/mysql"
    $data = "$dataDrive/mysql-data"
    $client = "$mysql/bin/mysql.exe"
    $server = "$mysql/bin/mysqld.exe"
    if (-not (Test-Path -LiteralPath (Join-Path $data 'mysql'))) {
        & $server --no-defaults --initialize-insecure "--basedir=$mysql" "--datadir=$data" --console
        if ($LASTEXITCODE -ne 0) { throw 'MySQL не удалось подготовить.' }
    }

    $arguments = @('--no-defaults',"--basedir=$mysql","--datadir=$data",
        '--bind-address=127.0.0.1','--port=3317','--mysqlx=OFF','--local-infile=OFF','--skip-log-bin')
    $dbProcess = Start-Process -FilePath $server -ArgumentList $arguments -WorkingDirectory "$drive/" -WindowStyle Hidden -PassThru
    $ready = $false
    for ($i=0; $i -lt 50; $i++) {
        if ($dbProcess.HasExited) { throw 'MySQL не запустился. Проверьте журнал .err в папке .local/mysql-data.' }
        $socket = New-Object Net.Sockets.TcpClient
        try {
            $socket.Connect('127.0.0.1',3317)
            $ready = $true
            break
        } catch { Start-Sleep -Milliseconds 200 } finally { $socket.Dispose() }
    }
    if (-not $ready) { throw 'MySQL не ответил на порту 3317.' }

    $initialized = Join-Path $local 'mysql-configured'
    if (-not (Test-Path -LiteralPath $initialized)) {
        if ($settings.database -notmatch '^[a-f0-9]{48}$' -or $settings.root -notmatch '^[a-f0-9]{48}$') {
            throw 'Настройки базы имеют неподдерживаемый формат.'
        }
        @"
CREATE DATABASE IF NOT EXISTS gamevolt CHARACTER SET utf8mb4;
CREATE USER IF NOT EXISTS 'gamevolt'@'localhost' IDENTIFIED BY '$($settings.database)';
GRANT ALL PRIVILEGES ON gamevolt.* TO 'gamevolt'@'localhost';
ALTER USER 'root'@'localhost' IDENTIFIED BY '$($settings.root)';
"@ | & $client --no-defaults --protocol=TCP --host=127.0.0.1 --port=3317 --user=root
        if ($LASTEXITCODE -ne 0) { throw 'Не удалось создать локальную базу и учётную запись.' }
        New-Item -ItemType File -Path $initialized | Out-Null
    }

    $env:MYSQLHOST = '127.0.0.1'
    $env:MYSQLPORT = '3317'
    $env:MYSQLUSER = 'gamevolt'
    $env:MYSQLDATABASE = 'gamevolt'
    $env:MYSQLPASSWORD = $settings.database

    if (!$env:ADMIN_EMAIL) {
        $env:ADMIN_EMAIL = Read-Host "Почта администратора (Enter для admin@gamevolt.example)"
        if (!$env:ADMIN_EMAIL) { $env:ADMIN_EMAIL = 'admin@gamevolt.example' }
    }
    if (!$env:ADMIN_PASSWORD -and !$env:ADMIN_PASSWORD_HASH) {
        $secure = Read-Host "Пароль администратора (минимум 10 символов)" -AsSecureString
        $env:ADMIN_PASSWORD = [Net.NetworkCredential]::new("",$secure).Password
    }


    $modules = Join-Path (Split-Path -Parent $php) 'ext'
    & $php -d "extension_dir=$modules" -d 'extension=pdo_mysql' (Join-Path $site 'db.php')
    if ($LASTEXITCODE -ne 0) { throw 'Не удалось создать таблицы проекта.' }

    if (-not $NoBrowser) {
        Start-Job -ScriptBlock {
            param($url)
            for ($n=0; $n -lt 25; $n++) {
                try {
                    if ((Invoke-RestMethod ($url + 'health.php') -TimeoutSec 1) -eq 'ok') {
                        Start-Process $url
                        break
                    }
                } catch {}
                Start-Sleep -Milliseconds 250
            }
        } -ArgumentList $address | Out-Null
    }
    Write-Host "Сайт: $address"

    & $php -d "extension_dir=$modules" -d 'extension=pdo_mysql' -S 127.0.0.1:8097 -t (Join-Path $site 'public')
} finally {
    if ($dbProcess -and -not $dbProcess.HasExited) {
        Stop-Process -Id $dbProcess.Id
        $dbProcess.WaitForExit()
    }
    if ($mounted) { & subst.exe $dataDrive /d }
    & subst.exe $drive /d
}



