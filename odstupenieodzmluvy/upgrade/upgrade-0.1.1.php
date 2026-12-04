<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_0_1_1($module)
{
    $key = Odstupenieodzmluvy::CONFIG_GUEST_METHODS;

    return Configuration::getGlobalValue($key) !== false || Configuration::updateGlobalValue($key, 'email');
}
