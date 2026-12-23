<?php
declare(strict_types=1);

require __DIR__.'/db.php';
// У других локальных PHP-проектов могут быть свои сессии на том же хосте.
session_name('GAMEVOLTSESSID');
session_start([
    'cookie_httponly'=>true, 'cookie_samesite'=>'Lax', 'use_strict_mode'=>true,
    'cookie_secure'=>isset($_SERVER['HTTPS']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')==='https'
]);
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; img-src 'self' https:; form-action 'self'; object-src 'none'; base-uri 'none'; frame-ancestors 'none'");
$_SESSION['csrf'] ??= bin2hex(random_bytes(24));
$_SESSION['cart'] ??= [];

function e($s): string {return htmlspecialchars((string)$s, ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function rub($n): string {return number_format((float)$n,0,',',' ')." ₽";}
function param($key): string {
    $v=($_SERVER['REQUEST_METHOD']==='POST'?$_POST:$_GET)[$key]??'';
    return is_string($v)?trim($v):'';
}
function go(string $url,string $message=''): never {
    if ($message) $_SESSION['note']=$message;
    header('Location: ?p='.$url,true,303);
    exit;
}
function field(string $name,int $limit,int $min=1):string {
    $s=param($name);
    if (!preg_match('/^.{'.$min.','.$limit.'}$/usD',$s)) throw new DomainException("Заполните все поля и проверьте длину текста.");
    return $s;
}
function game(int $id):array {
    return row('SELECT * FROM games WHERE id=? AND active=1',[$id])??throw new DomainException('Игра больше не продаётся.');
}
function basket(bool $lock=false):array {
    $ids=array_keys($_SESSION['cart']);
    if (!$ids) return [];
    $sql='SELECT * FROM games WHERE active=1 AND id IN ('.implode(',',array_fill(0,count($ids),'?')).') ORDER BY id';
    return query($sql.($lock?' FOR UPDATE':''),$ids)->fetchAll();
}
function totals(array $games): array {
    $sum=array_sum(array_column($games,'price'));
    $discount=!empty($_SESSION['promo'])?(int)round($sum*.1):0;
    return [$sum,$discount,$sum-$discount];
}
function purchased(int $uid,int $gid):bool {
    return (bool)row('SELECT o.id FROM orders o JOIN order_items i ON i.order_id=o.id WHERE o.user_id=? AND i.game_id=? LIMIT 1',[$uid,$gid]);
}
function pay(int $uid): void {
    global $db;
    $method=param('method');
    if (!in_array($method,['Карта','СБП'],true)) throw new DomainException('Выберите способ оплаты.');
    $db->beginTransaction();
    $games=basket(true);
    [,, $total]=totals($games);
    if (!$games || count($games)!==count($_SESSION['cart']) || param('total')!==(string)$total) {
        throw new DomainException('Корзина изменилась. Проверьте сумму и наличие игр.');
    }
    query('INSERT INTO orders(user_id,total,promo,method) VALUES(?,?,?,?)',[$uid,$total,$_SESSION['promo']??'',$method]);
    $order=(int)$db->lastInsertId();
    foreach ($games as $g) {
        $key='DEMO-'.implode('-',str_split(strtoupper(bin2hex(random_bytes(10))),5));
        query('INSERT INTO order_items(order_id,game_id,title,price,demo_key) VALUES(?,?,?,?,?)',[$order,$g['id'],$g['title'],$g['price'],$key]);
    }
    $db->commit();
    unset($_SESSION['cart'],$_SESSION['promo']);
    go('account',"Заказ № $order оформлен. Демо-ключи доступны в библиотеке.");
}

$page=param('p') ?: 'home';
$id=(int)param('id');
$uid=(int)($_SESSION['uid']??0);
$user=$uid?row('SELECT id,name,email,admin FROM users WHERE id=?',[$uid]):null;
$admin=(bool)($user['admin']??false);
if (!$user) $uid=0;
$error='';
$note=$_SESSION['note']??'';
unset($_SESSION['note']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        $action=param('action');
        if (!hash_equals($_SESSION['csrf'],param('csrf'))) {
            // Старая форма после входа не должна повторно создавать аккаунт.
            if ($uid && in_array($action,['register','login'],true)) {
                go($_SESSION['cart']?'cart':'account','Вы уже вошли в аккаунт.');
            }
            http_response_code(403);
            if (!$uid && in_array($action,['register','login'],true)) $page=$action;
            throw new DomainException('Срок действия формы истёк. Проверьте данные и отправьте её ещё раз.');
        }
        if (in_array($action,['login','register'],true)) {
            if ($uid) go('account','Вы уже вошли в аккаунт.');
            $page=$action;
            $email=strtolower(field('email',190));
            if (!filter_var($email,FILTER_VALIDATE_EMAIL)) throw new DomainException('Укажите корректный адрес почты.');
            $pw=$_POST['password']??'';
            if (!is_string($pw) || strlen($pw)>72 || str_contains($pw,chr(0)) || !preg_match('/^.{8,}$/usD',$pw))
                throw new DomainException('Пароль должен содержать минимум 8 символов и занимать до 72 байт.');
            if ($action==='register') {
                $name=field('name',60,2);
                if ($email===$adminEmail || row('SELECT id FROM users WHERE email=?',[$email])) throw new DomainException('Почта уже занята. Войдите в аккаунт.');
                query('INSERT INTO users(name,email,password_hash) VALUES(?,?,?)',[$name,$email,password_hash($pw,PASSWORD_DEFAULT)]);
                $accountId=$db->lastInsertId();
            } else {
                $account=row('SELECT * FROM users WHERE email=?',[$email]);
                if (!$account || !password_verify($pw,$account['password_hash'])) throw new DomainException('Неверная почта или пароль.');
                $accountId=$account['id'];
            }
            session_regenerate_id(true);
            $_SESSION['uid']=(int)$accountId;
            $_SESSION['csrf']=bin2hex(random_bytes(24));
            go($_SESSION['cart']?'cart':'account',
                $action==='register'?'Аккаунт создан. Добро пожаловать в GameVolt!':'Вы вошли в аккаунт.');
        }
        if ($action==='add') {
            game($id);
            $_SESSION['cart'][$id]=true;
            go('cart','Игра в корзине.');
        }
        if ($action==='remove') {
            unset($_SESSION['cart'][$id]);
            if (!$_SESSION['cart']) unset($_SESSION['promo']);
            go('cart');
        }
        if ($action==='promo') {
            $page='cart';
            $code=strtoupper(param('promo'));
            if ($code!=='' && $code!=='VOLT10') throw new DomainException('Промокод не найден.');
            $_SESSION['promo']=$code;
            go('cart',$code?'Скидка 10% применена.':'Промокод отключён.');
        }
        if (!$user) go('login','Для продолжения войдите в аккаунт.');
        if ($action==='logout') {
            $_SESSION=[];
            session_destroy();
            go('home');
        }
        if ($action==='buy') {
            $page='cart';
            pay($uid);
        }
        if ($action==='fav') {
            $exists=row('SELECT game_id FROM favorites WHERE user_id=? AND game_id=?',[$uid,$id]);
            if ($exists) query('DELETE FROM favorites WHERE user_id=? AND game_id=?',[$uid,$id]);
            else {
                game($id);
                query('INSERT IGNORE INTO favorites VALUES(?,?)',[$uid,$id]);
            }
            go($page==='favorites'?'favorites':'game&id='.$id, $exists?'Игра убрана из избранного.':'Игра добавлена в избранное.');
        }
        if ($action==='review') {
            $page='game';
            if (!purchased($uid,$id)) throw new DomainException('Для отзыва нужно купить игру.');
            $score=(int)param('rating');
            if ($score<1 || $score>5) throw new DomainException('Оценка от 1 до 5.');
            $body=field('body',1000);
            query('INSERT INTO reviews(user_id,game_id,rating,body) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE rating=?,body=?',
                [$uid,$id,$score,$body,$score,$body]);
            go('game&id='.$id,'Отзыв сохранён.');
        }
        if (!$admin) {http_response_code(403);$page='forbidden';throw new DomainException('Для этого действия нужны права администратора.');}
        if ($action==='toggle') {
            query('UPDATE games SET active=1-active WHERE id=?',[$id]);
            go('admin','Публикация изменена. У покупателей остались все ключи.');
        }
        if ($action==='save') {
            $page='edit';
            $price=filter_var(param('price'),FILTER_VALIDATE_INT);
            if (!$price || $price<1 || $price>1000000) throw new DomainException('Допустимая цена от 1 до 1 000 000 ₽.');
            $cover=field('cover',500);
            $localCover=preg_match('~^assets/covers/[\w.-]+\.(jpg|webp|png|jpeg)$~iD',$cover)
                && is_file(dirname($_SERVER['SCRIPT_FILENAME']).'/'.$cover);
            if (!$localCover && !(filter_var($cover,FILTER_VALIDATE_URL) && str_starts_with($cover,'https://')))
                throw new DomainException('Укажите HTTPS-ссылку или существующую обложку из assets/covers/.');
            $data=[field('title',120),field('genre',90),$price,field('description',4000),field('requirements',4000),$cover];
            if ($id) query('UPDATE games SET title=?,genre=?,price=?,description=?,requirements=?,cover=? WHERE id=?',[...$data,$id]);
            else query('INSERT INTO games(title,genre,price,description,requirements,cover) VALUES(?,?,?,?,?,?)',$data);
            go('admin','Игра сохранена.');
        }
        go('home');
    } catch (DomainException $ex) {
        if ($db->inTransaction()) $db->rollBack();
        $error=$ex->getMessage();
    } catch (PDOException $ex) {
        if ($db->inTransaction()) $db->rollBack();
        if ($ex->getCode()==='23000') {
            $error='Такая запись уже существует. Проверьте почту или название игры.';
        } else {
            error_log('GameVolt: SQLSTATE '.$ex->getCode());
            http_response_code(503);
            $error='Не удалось сохранить данные. Повторите попытку позже.';
        }
    }
}

if (in_array($page,['admin','edit'],true) && !$admin) {http_response_code(403); $page='forbidden';}
if (in_array($page,['account','favorites'],true) && !$user) go('login');
if ($page==='game' || ($page==='edit' && $id)) {
    $selected=row('SELECT * FROM games WHERE id=?'.($page==='edit'?'':' AND active=1'),[$id]);
    if (!$selected) {http_response_code(404);$page='missing';}
}

