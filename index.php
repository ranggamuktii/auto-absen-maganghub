<?php
declare(strict_types=1);

$portal = is_dir(__DIR__.'/portal') ? __DIR__.'/portal' : dirname(__DIR__).'/portal';
require $portal.'/front.php';
