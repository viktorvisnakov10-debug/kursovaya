<?php
declare(strict_types=1);
require dirname(__DIR__).'/actions.php';
function form($action,$id=0,$page='home',$class='') {
    echo '<form method="post" class="'.e($class).'">';
    foreach (['csrf'=>$_SESSION['csrf'],'action'=>$action,'id'=>$id,'p'=>$page] as $k=>$v)
        echo '<input type="hidden" name="'.$k.'" value="'.e($v).'">';
}
function button($action,$text,$id=0,$page='home',$cls='') {
    form($action,$id,$page);
    echo '<button class="'.e($cls).'">'.e($text).'</button></form>';
}
function brand(){?>
<a class="brand" href="?p=home"><svg viewBox="0 0 32 40" aria-hidden="true"><path fill="currentColor" d="M17 1 1 24h12L9 39l22-26H18l6-12Z"/></svg>GameVolt</a>
<?php }
function cards($rows) {
    if (!$rows) {echo '<p class="box">Здесь пока нет игр. <a href="?p=catalog">Перейти в каталог →</a></p>';return;}
    echo '<div class="grid">';
    foreach ($rows as $g) { ?>
        <a class="game" href="?p=game&amp;id=<?=$g['id']?>">
            <img loading="lazy" src="<?=e($g['cover'])?>" alt="" width="460" height="215">
            <div class="line"><small><?=e($g['genre'])?></small><small><?=$g['stars']?'★ '.e($g['stars']):'ПК'?></small></div>
            <h3><?=e($g['title'])?></h3>
            <div class="line"><strong><?=rub($g['price'])?></strong><span>Подробнее ↗</span></div>
        </a>
    <?php }
    echo '</div>';
}
$list='SELECT g.*, (SELECT ROUND(AVG(r.rating),1) FROM reviews r WHERE r.game_id=g.id) stars FROM games g ';
$titles=['home'=>'Игры для ПК','catalog'=>'Каталог игр','game'=>$selected['title']??'Игра','cart'=>'Корзина',
'favorites'=>'Избранное','help'=>'Помощь','register'=>'Регистрация','login'=>'Вход','account'=>'Моя библиотека',
'admin'=>'Управление магазином','edit'=>$id?'Изменить игру':'Добавить игру','missing'=>'Игра недоступна','forbidden'=>'Доступ ограничен'];
if(!isset($titles[$page])) {http_response_code(404);$page='missing';}
$title=$titles[$page];
?>
<!DOCTYPE html>
<html lang="ru"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?=e($title)?> · GameVolt</title>
<link rel="icon" href="assets/pad.svg">
<link rel="stylesheet" href="assets/shop.css?v=2"><script src="assets/shop.js?v=2" defer></script>
</head>
<body>
<div class="voltage" aria-hidden="true"></div>
<header><div class="wrap bar">
<?php brand()?>
<button class="sub mobile" id="toggle" aria-expanded="false" aria-controls="nav">Меню</button>
<nav id="nav">
<?php foreach(['catalog'=>'Каталог','favorites'=>'Избранное','help'=>'Помощь']+($admin?['admin'=>'Управление']:[]) as $p=>$label):?>
<a href="?p=<?=$p?>" <?=$page===$p?'aria-current="page"':''?>><?=$label?></a>
<?php endforeach?>
</nav>
<div class="tools">
<a class="cart" href="?p=cart" aria-label="Корзина, игр <?=count($_SESSION['cart'])?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="M1 3h3l3 13h12l3-9H5M8 20h2m7 0h2" stroke-linecap="round"/></svg><?=count($_SESSION['cart'])?></a>
<a class="btn sub" href="?p=<?=$uid?'account':'login'?>"><?=$uid?'Кабинет':'Войти'?></a>
<?php if($uid) button('logout','Выйти',0,'home','plain');?>
</div></div></header>
<main class="wrap">
<?php if ($note || $error): ?><p role="<?=$error?'alert':'status'?>" class="notice <?=$error?'warning':'success'?>"><?=e($error?:$note)?></p><?php endif?>
<?php if ($page==='home'): ?>
<section class="hero">
<div>
<small class="tag">Цифровой магазин игр для ПК</small>
<h1>Заряд для<br><em>твоего ПК</em></h1>
<p>Выбирай игру, собирай библиотеку и получай демо-ключи сразу после оформления.</p>
<a class="btn" href="?p=catalog">Выбрать игру <b>↗</b></a>
</div>
<img src="assets/pad.svg" alt="Чёрный геймпад с оранжевой подсветкой">
</section>
<div class="features">
<div><i>01</i><b>Демо-ключи</b><span>В личном кабинете</span></div>
<div><i>02</i><b>Скидка 10%</b><span>По промокоду VOLT10</span></div>
<div><i>03</i><b>Учебная оплата</b><span>Без списания денег</span></div>
</div>
<div class="line head"><h2>Выбор GameVolt</h2><a href="?p=catalog">Все игры ↗</a></div>
<?php cards(query($list.'WHERE active=1 ORDER BY id LIMIT 8')->fetchAll()) ?>
<?php elseif($page==='catalog'):
$q=param('q');$genre=param('genre');$sort=param('sort');$price=param('price');
$order=['asc'=>'price ASC','desc'=>'price DESC','stars'=>'stars DESC','name'=>'title ASC'];
$args=[];$filter=' WHERE active=1';
if ($q!=='') {$filter.=" AND LOCATE(?,title)>0";$args[]=$q;}
if ($genre!=='') {$filter.=' AND genre=?';$args[]=$genre;}
if (is_numeric($price)) {$filter.=' AND price<=?';$args[]=(int)$price;}
$games=query($list.$filter.' ORDER BY '.($order[$sort]??'id').', g.id',$args)->fetchAll();
?>
<h1><?=$title?> <sup><?=count($games)?></sup></h1>
<form class="filter box" method="get">
<input type="hidden" name="p" value="catalog">
<label>Поиск<input type="search" name="q" placeholder="Название игры" value="<?=e($q)?>"></label>
<label>Жанр<select name="genre"><option value="">Все жанры</option>
<?php foreach(query('SELECT DISTINCT genre FROM games WHERE active=1 ORDER BY genre') as $r):?>
<option <?=$r['genre']===$genre?'selected':''?>><?=e($r['genre'])?></option>
<?php endforeach?></select></label>
<label>Цена до, ₽<input type="number" min="0" max="1000000" name="price" value="<?=e($price)?>" placeholder="Без лимита"></label>
<label>Сортировка<select name="sort">
<?php foreach([''=>'По умолчанию','asc'=>'Сначала дешевле','desc'=>'Сначала дороже','stars'=>'По рейтингу','name'=>'По названию'] as $k=>$v):?>
<option value="<?=$k?>" <?=$sort===$k?'selected':''?>><?=$v?></option>
<?php endforeach?></select></label>
<button>Найти</button><a href="?p=catalog">Сбросить</a>
</form>
<?php cards($games) ?>
<?php elseif($page==='game'):
$g=$selected;
$fav=row('SELECT game_id FROM favorites WHERE user_id=? AND game_id=?',[$uid,$id]);
$reviews=query('SELECT r.*,u.name FROM reviews r JOIN users u ON u.id=r.user_id WHERE game_id=? ORDER BY updated_at DESC',[$id])->fetchAll();
$mine=array_column($reviews,null,'user_id')[$uid]??[];
?>
<a href="?p=catalog">← В каталог</a>
<h1><?=e($title)?></h1>
<div class="split">
<section>
<img class="poster" id="poster" src="<?=e($g['cover'])?>" alt="<?=e($title)?>">
<div class="shots">
<?php $images=[$g['cover']];for ($j=1;$j<=3;$j++){
    $path='assets/shots/'.pathinfo($g['cover'],PATHINFO_FILENAME).'-'.$j.'.jpg';
    if (str_starts_with($g['cover'],'assets/covers/') && is_file(__DIR__.'/'.$path)) $images[]=$path;
}
if(count($images)>1) foreach ($images as $i=>$src):?>
<button class="thumb" aria-label="Кадр <?=$i+1?>" aria-pressed="<?=$i?'false':'true'?>"><img src="<?=e($src)?>" alt=""></button>
<?php endforeach?>
</div></section>
<aside class="box">
<small>ПК · <?=e($g['genre'])?> · <?=$reviews?'★ '.round(array_sum(array_column($reviews,'rating'))/count($reviews),1):'Нет оценок'?></small>
<p><?=e($g['description'])?></p><h2><?=rub($g['price'])?></h2>
<div class="actions">
<?php if (isset($_SESSION['cart'][$id])): ?><a class="btn" href="?p=cart">В корзине →</a>
<?php else: button('add','В корзину',$id);endif;
button('fav',$fav?'Убрать из избранного':'В избранное',$id,'game','sub')?>
</div><p>Учебный ключ. Активация в реальных игровых сервисах недоступна.</p>
</aside>
</div>
<h2>Системные требования</h2><p><?=e($g['requirements'])?></p>
<h2>Отзывы (<?=count($reviews)?>)</h2>
<?php if ($uid && purchased($uid,$id)): form('review',$id,'game','box stack');?>
<label>Ваша оценка<select name="rating"><?php for($j=5;$j>0;$j--):?><option <?=($mine['rating']??0)==$j?'selected':''?>><?=$j?></option><?php endfor?></select></label>
<label>Ваш отзыв<textarea maxlength="1000" required name="body"><?=e($mine['body']??'')?></textarea></label>
<button><?=$mine?'Обновить отзыв':'Оставить отзыв'?></button></form>
<?php else:?><p>Оценить игру можно после покупки.</p><?php endif?>
<?php foreach ($reviews as $r):?><article class="box"><b><?=e($r['name'])?> · ★ <?=$r['rating']?></b><p><?=e($r['body'])?></p></article><?php endforeach?>
<?php elseif (in_array($page,['register','login'])): $new=$page==='register';?>
<section class="auth">
<?php form($page,0,$page,'stack box');?>
<h1><?=$title?></h1>
<?php if($new):?><label>Имя<input name="name" minlength="2" maxlength="60" required autocomplete="name" value="<?=e(param('name'))?>"></label><?php endif?>
<label>Электронная почта<input type="email" name="email" maxlength="190" required autocomplete="email" value="<?=e(param('email'))?>"></label>
<label>Пароль<input type="password" name="password" required minlength="8" maxlength="72" autocomplete="<?=$new?'new':'current'?>-password" placeholder="Минимум 8 символов"></label>
<label class="inline"><input type="checkbox" id="show"> Показать пароль</label>
<button><?=$new?'Создать аккаунт':'Войти'?></button>
<a href="?p=<?=$new?'login':'register'?>"><?=$new?'Уже есть аккаунт? Войти':'Зарегистрироваться'?></a>
</form></section>
<?php elseif($page==='favorites'):?>
<h1><?=$title?></h1>
<?php cards(query($list.' JOIN favorites f ON f.game_id=g.id WHERE f.user_id=? AND g.active=1',[$uid])->fetchAll()) ?>
<?php elseif($page==='cart'):
$games=basket(); $_SESSION['cart']=array_fill_keys(array_column($games,'id'),true);
[$sum,$discount,$total]=totals($games);?>
<h1><?=$title?></h1>
<?php if (!$games):?><p>Корзина пуста. <a href="?p=catalog">Выбрать игру →</a></p><?php else:?>
<div class="split"><section>
<?php foreach($games as $g):?>
<article class="entry">
<a href="?p=game&amp;id=<?=$g['id']?>"><img src="<?=e($g['cover'])?>" alt=""></a>
<div><b><?=e($g['title'])?></b><p><?=rub($g['price'])?></p></div>
<?php button('remove','Убрать',$g['id'],'cart','plain')?>
</article><?php endforeach?>
<?php form('promo',0,'cart','actions')?>
<label>Промокод<input name="promo" placeholder="VOLT10" value="<?=e($_SESSION['promo']??'')?>"></label><button class="sub">Применить</button>
</form>
</section>
<aside class="box">
<div class="line"><span>Игры (<?=count($games)?>)</span><b><?=rub($sum)?></b></div>
<p class="line"><span>Скидка</span><b>− <?=rub($discount)?></b></p>
<h2 class="line">Итого <span><?=rub($total)?></span></h2>
<p>Учебная покупка. Деньги не списываются, ключи работают только как пример.</p>
<?php if ($uid):form('buy',0,'cart','stack');?>
<input type="hidden" name="total" value="<?=$total?>">
<label>Демонстрационная оплата<select name="method"><option>Карта</option><option>СБП</option></select></label>
<button>Оплатить в деморежиме</button></form>
<?php else:?><a class="btn" href="?p=login">Войти для оформления</a><?php endif?>
</aside></div>
<?php endif?>
<?php elseif($page==='account'):?>
<p class="tag"><span data-greeting>Здравствуйте</span>, <?=e($user['name'])?></p>
<h1><?=$title?></h1>
<div class="actions"><span><?=e($user['email'])?></span><a href="?p=favorites">Избранное →</a><?php if ($admin):?><a href="?p=admin">Управление →</a><?php endif?></div>
<h2>История покупок</h2>
<?php $orders=query('SELECT * FROM orders WHERE user_id=? ORDER BY id DESC',[$uid])->fetchAll();
if(!$orders):?><p>Здесь появятся ваши игры и демо-ключи. <a href="?p=catalog">Выбрать игру →</a></p><?php endif?>
<?php foreach($orders as $o):?>
<article class="box">
<div class="line"><b>Заказ № <?=$o['id']?> · <?=date('d.m.Y',strtotime($o['created_at']))?></b><strong><?=rub($o['total'])?></strong></div>
<p><?=e($o['method'])?> · Демо-оплата <?=e($o['promo'])?></p>
<?php foreach(query('SELECT i.*,g.active FROM order_items i JOIN games g ON g.id=i.game_id WHERE order_id=?',[$o['id']]) as $item):?>
<div class="line item">
<?php if ($item['active']):?><a href="?p=game&amp;id=<?=$item['game_id']?>"><?=e($item['title'])?> ↗</a><?php else:?><span><?=e($item['title'])?> · снята с продажи</span><?php endif?>
<code><?=e($item['demo_key'])?></code></div>
<?php endforeach?>
</article><?php endforeach?>
<?php elseif($page==='admin'):?>
<h1><?=$title?></h1>
<div class="actions"><a href="?p=admin">Игры</a><a href="?p=admin&amp;tab=orders">Заказы</a><a href="?p=admin&amp;tab=stats">Статистика</a></div>
<?php if(param('tab')==='orders'):?>
<h2>Заказы</h2>
<?php $orders=query('SELECT o.*,u.email FROM orders o JOIN users u ON u.id=o.user_id ORDER BY o.id DESC')->fetchAll();
if(!$orders) echo '<p>Заказов пока нет.</p>';
foreach($orders as $o):?>
<article class="box"><div class="line"><b>№ <?=$o['id']?> · <?=e($o['email'])?></b><strong><?=rub($o['total'])?></strong></div>
<p><?=e($o['created_at'])?> UTC · <?=e($o['method'])?> · <?=e($o['promo'])?></p>
<?php foreach(query('SELECT title,price FROM order_items WHERE order_id=?',[$o['id']]) as $item):?>
<div class="line"><span><?=e($item['title'])?></span><span><?=rub($item['price'])?></span></div>
<?php endforeach?></article>
<?php endforeach?>
<?php elseif(param('tab')==='stats'):
$stats=row('SELECT COUNT(*) cnt, COALESCE(SUM(total),0) revenue, COALESCE(AVG(total),0) avg_total FROM orders');?>
<h2>Статистика</h2>
<div class="features">
<div><small>Заказы</small><b><?=$stats['cnt']?></b></div>
<div><small>Учебная выручка</small><b><?=rub($stats['revenue'])?></b></div>
<div><small>Средний чек</small><b><?=rub($stats['avg_total'])?></b></div>
</div>
<h2>Лидеры продаж</h2>
<?php foreach(query('SELECT g.title, COUNT(i.game_id) sold FROM games g LEFT JOIN order_items i ON i.game_id=g.id GROUP BY g.id ORDER BY sold DESC,g.title LIMIT 10') as $g):?>
<div class="line item"><b><?=e($g['title'])?></b><span><?=$g['sold']?> шт.</span></div>
<?php endforeach?>
<?php else:?>
<div class="line head"><h2>Игры</h2><a class="btn" href="?p=edit">Добавить игру</a></div>
<form class="actions"><input type="hidden" name="p" value="admin"><label>Поиск<input type="search" name="q" value="<?=e(param('q'))?>"></label><button class="sub">Искать</button></form>
<?php foreach(query('SELECT * FROM games WHERE LOCATE(?,title)>0 ORDER BY id DESC',[param('q')]) as $g):?>
<div class="line item"><b><?=e($g['title'])?> · <?=rub($g['price'])?></b>
<div class="actions"><span><?=$g['active']?'В продаже':'Скрыта'?></span><a href="?p=edit&amp;id=<?=$g['id']?>">Изменить</a>
<?php button('toggle',$g['active']?'Снять с продажи':'Вернуть в каталог',$g['id'],'admin','sub')?></div></div>
<?php endforeach;endif?>
<?php elseif($page==='edit'):
$input=$error?$_POST:($selected??[]);?>
<a href="?p=admin">← Управление</a>
<h1><?=$title?></h1>
<?php form('save',$id,'edit','stack box');?>
<?php foreach(['title'=>['Название',120],'genre'=>['Жанр',90],'price'=>['Цена, ₽',7],'cover'=>['Обложка (HTTPS или путь в assets/covers/)',500]] as $key=>[$label,$max]):?>
<label><?=$label?><input name="<?=$key?>" <?=$key==='price'?'type="number" min="1" max="1000000"':''?> maxlength="<?=$max?>" required value="<?=e($input[$key]??'')?>"></label>
<?php endforeach?>
<label>Описание<textarea name="description" rows="4" required maxlength="4000"><?=e($input['description']??'')?></textarea></label>
<label>Системные требования<textarea name="requirements" required rows="4" maxlength="4000"><?=e($input['requirements']??'')?></textarea></label>
<button>Сохранить</button></form>
<?php elseif($page==='help'):?>
<h1>Помощь</h1>
<?php foreach([
'Как выбрать игру?'=>'В каталоге задайте жанр и бюджет. В карточке проверьте системные требования, посмотрите кадры игры и отзывы.',
'Как сохранить игру на будущее?'=>'Войдите в аккаунт и нажмите «В избранное» в карточке. Избранное доступно с любого устройства после входа.',
'Как получить скидку?'=>'Введите VOLT10 в корзине и нажмите «Применить». Скидка составляет 10% от общей суммы с округлением до рубля. Чтобы убрать скидку, примените пустое поле.',
'Как оформить заказ?'=>'Добавьте игру в корзину, войдите в аккаунт и выберите карту или СБП. Нажмите «Оплатить в деморежиме». Проект учебный. Мы не запрашиваем реквизиты и не списываем деньги.',
'Где найти ключи?'=>'В разделе «Кабинет» каждый заказ содержит учебный ключ с префиксом DEMO. Его нельзя активировать на игровых платформах.',
'Как оценить игру?'=>'Откройте купленную игру из библиотеки. Выберите от одной до пяти звёзд и оставьте отзыв. Повторная отправка обновит вашу оценку.',
'Почему игра исчезла из каталога?'=>'Администратор может снять её с продажи. История заказа и демонстрационный ключ останутся в кабинете.'
] as $q=>$a):?>
<details><summary><?=$q?></summary><p><?=$a?></p></details>
<?php endforeach?>
<?php else:?><h1><?=$title?></h1><a href="?p=catalog">Вернуться в каталог →</a><?php endif?>
</main>
<footer><div class="wrap line">
<?php brand()?>
<span>© <?=date('Y')?> ИП «Vishnya»</span>
<div class="actions"><a href="?p=catalog">Каталог</a><a href="?p=help">Помощь</a></div>
<time id="clock"></time>
</div></footer>
</body></html>
