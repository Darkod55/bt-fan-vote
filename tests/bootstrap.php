<?php

declare(strict_types=1);

define('ABSPATH', dirname(__DIR__) . '/');

if (!defined('BT_FAN_VOTE_DIR')) {
    define('BT_FAN_VOTE_DIR', dirname(__DIR__) . '/');
}

require BT_FAN_VOTE_DIR . 'includes/Autoloader.php';

BlackTartan\FanVote\Autoloader::register();

require __DIR__ . '/Support/Fakes.php';
require __DIR__ . '/Support/MemoryStores.php';
require __DIR__ . '/Support/MemoryLoginTokenStore.php';
