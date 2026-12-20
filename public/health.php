<?php
require dirname(__DIR__).'/db.php';
if(!row('SELECT id FROM games LIMIT 1')) {http_response_code(503);exit;}
echo 'ok';
