<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__, 3) . '/config/config.inc.php';
require_once dirname(__DIR__) . '/odstupenieodzmluvy.php';

$context = Context::getContext();
foreach (Shop::getShops(true, null, true) as $shopId) {
    $context->shop = new Shop((int) $shopId);
    Shop::setContext(Shop::CONTEXT_SHOP, (int) $shopId);
    if (!Module::isEnabled('odstupenieodzmluvy')) {
        continue;
    }

    try {
        WithdrawalMail::drain((int) $shopId);
    } catch (Throwable $exception) {
        fwrite(STDERR, 'Čakajúce e-maily pre obchod ' . (int) $shopId . " sa nepodarilo spracovať.\n");
    }
}
WithdrawalVerification::purge();
