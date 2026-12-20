<?php
declare(strict_types=1);

ini_set('display_errors', '0');
set_exception_handler(function(Throwable $error) {
    error_log(get_class($error).' '.$error->getCode().' at '.basename($error->getFile()).':'.$error->getLine());
    http_response_code(503);
    echo 'GameVolt: сервис временно недоступен. Повторите попытку позже.';
    exit(1);
});

function query(string $sql, array $params=[]): PDOStatement {
    global $db;
    $q=$db->prepare($sql);
    $q->execute($params);
    return $q;
}
function row(string $sql,array $args=[]): ?array {
    return query($sql,$args)->fetch() ?: null;
}
function dbSetup(): void {
    global $db, $adminEmail;
    $adminHash=getenv('ADMIN_PASSWORD_HASH');
    if (!$adminHash && strlen((string)getenv('ADMIN_PASSWORD'))>=10) {
        $adminHash=password_hash(getenv('ADMIN_PASSWORD'),PASSWORD_DEFAULT);
    }
    if (!$adminHash || !password_get_info($adminHash)['algo']) {
        throw new RuntimeException('Configure administrator');
    }
    if (!query("SELECT GET_LOCK('gv_init',15)")->fetchColumn()) throw new RuntimeException();
    try {
        $db->exec(file_get_contents(__DIR__.'/data/schema.sql'));
        $db->beginTransaction();
        if (!row('SELECT id FROM games LIMIT 1')) {
            $games=json_decode(file_get_contents(__DIR__.'/data/games.json'),true,512,JSON_THROW_ON_ERROR);
            if (!$games) throw new RuntimeException('No catalog');
            foreach ($games as $g) {
                query('INSERT INTO games(title,genre,price,description,requirements,cover) VALUES(?,?,?,?,?,?)',
                    [$g['title'],$g['genre'],$g['price'],$g['description'],$g['requirements'],$g['cover']]);
            }
        }
        query("UPDATE users SET admin=0,password_hash='' WHERE admin=1 AND email<>?",[$adminEmail]);
        query("INSERT INTO users(name,email,password_hash,admin) VALUES('Виктор',?,?,1)
            ON DUPLICATE KEY UPDATE password_hash=IF(admin=1,?,password_hash)",[$adminEmail,$adminHash,$adminHash]);
        if (!row('SELECT id FROM users WHERE email=? AND admin=1',[$adminEmail])) throw new RuntimeException();
        $db->commit();
    } finally {
        if ($db->inTransaction()) $db->rollBack();
        query("SELECT RELEASE_LOCK('gv_init')");
    }
}
$adminEmail=strtolower(getenv('ADMIN_EMAIL') ?: 'admin@gamevolt.example');
$dsn=sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',getenv('MYSQLHOST') ?: '127.0.0.1',
    getenv('MYSQLPORT') ?: 3306,getenv('MYSQLDATABASE') ?: 'gamevolt');
$db=new PDO($dsn,getenv('MYSQLUSER') ?: 'gamevolt',getenv('MYSQLPASSWORD'),[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_TIMEOUT=>6]);
if (PHP_SAPI==='cli') {
    dbSetup();
    echo "GameVolt OK\n";
}

