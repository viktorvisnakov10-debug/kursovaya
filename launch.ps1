param([switch]$NoBrowser, [switch]$ResetAdminPassword)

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
    if ($ResetAdminPassword) { throw 'Сначала остановите сайт клавишами Ctrl+C в окне запуска.' }
    if (-not $NoBrowser) { Start-Process $address }
    return
}
if (!(Test-Path -LiteralPath $php) -or !(Test-Path -LiteralPath $server) -or !(Test-Path -LiteralPath $client) -or !(Test-Path -LiteralPath (Join-Path $runtime 'php/ext/php_pdo_mysql.dll'))) {
    throw 'В папке .runtime нужны переносимые PHP с pdo_mysql и MySQL. Для запуска также можно использовать Docker.'
}

foreach ($port in 3317,8097) {
    if ([Net.NetworkInformation.IPGlobalProperties]::GetIPGlobalProperties().GetActiveTcpListeners().Port -contains $port) {
        throw "Порт $port уже занят. Закройте другую копию сайта или службу на этом порту."
    }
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

    $modules = Join-Path (Split-Path -Parent $php) 'ext'
    $phpArgs = @('-d',"extension_dir=$modules",'-d','extension=pdo_mysql')
    $setup = Join-Path $site 'db.php'
    $existing = & $php @phpArgs $setup --admin-email
    if ($LASTEXITCODE -ne 0) { throw 'Не удалось подключиться к базе GameVolt. Проверьте .local и журнал MySQL.' }
    if ($existing) {
        $env:ADMIN_EMAIL = $existing
    } elseif ($ResetAdminPassword) {
        throw 'Администратора ещё нет. Сначала выполните обычный запуск.'
    } elseif (!$env:ADMIN_EMAIL) {
        $env:ADMIN_EMAIL = Read-Host "Почта первого администратора (Enter для admin@gamevolt.example)"
        if (!$env:ADMIN_EMAIL) { $env:ADMIN_EMAIL = 'admin@gamevolt.example' }
    }
    Write-Host "Администратор GameVolt: $env:ADMIN_EMAIL"
    $mode = '--init'
    if ($ResetAdminPassword) {
        if ((Read-Host 'Сменить пароль указанного администратора? Введите ДА для подтверждения') -ne 'ДА') { return }
        $mode = '--reset-admin'
        $env:ADMIN_PASSWORD_HASH = $null
    }
    if ($ResetAdminPassword -or (!$existing -and !$env:ADMIN_PASSWORD -and !$env:ADMIN_PASSWORD_HASH)) {
        $secure = Read-Host 'Новый пароль администратора (от 10 символов, до 72 байт)' -AsSecureString
        $env:ADMIN_PASSWORD = [Net.NetworkCredential]::new("",$secure).Password
    }
    & $php @phpArgs $setup $mode
    $env:ADMIN_PASSWORD = $null
    $env:ADMIN_PASSWORD_HASH = $null
    if ($LASTEXITCODE -ne 0) { throw 'Ошибка подготовки магазина. При первом запуске укажите свободную почту и пароль от 10 символов (до 72 байт).' }
    if ($ResetAdminPassword) { Write-Host 'Пароль изменён.' }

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

    Write-Host 'Оставьте это окно открытым. Для остановки нажмите Ctrl+C.'
    & $php @phpArgs -S 127.0.0.1:8097 -t (Join-Path $site 'public')
    if ($LASTEXITCODE -ne 0) { throw 'Сервер PHP остановлен. Проверьте порт 8097.' }
} finally {
    if ($dbProcess -and -not $dbProcess.HasExited) {
        # MySQL 8 запускает дочерний процесс. Останавливаем сам сервер до отключения временных дисков.
        $oldPassword = $env:MYSQL_PWD
        try {
            if (Test-Path -LiteralPath (Join-Path $local 'mysql-configured')) { $env:MYSQL_PWD = $settings.root }
            & $client --no-defaults --protocol=TCP --host=127.0.0.1 --port=3317 --user=root --connect-timeout=3 -e SHUTDOWN
        } finally { $env:MYSQL_PWD = $oldPassword }
        if (!$dbProcess.WaitForExit(15000)) { throw 'MySQL ещё работает. Временные пути сохранены. Повторите запуск после перезагрузки Windows.' }
    }
    if ($mounted) { & subst.exe $dataDrive /d }
    & subst.exe $drive /d
}



