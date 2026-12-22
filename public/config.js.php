<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/bootstrap.php';
header('Content-Type: application/javascript; charset=utf-8');
$key=envv('GOOGLE_MAPS_BROWSER_KEY','');
echo 'window.NOON_CONFIG = { apiBase: "/api", googleMapsBrowserKey: '.json_encode($key, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)." };";
