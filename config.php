<?php

function configValue($name, $default) {
    // Runtime environment variables override safe local-development defaults.
    $value = getenv($name);
    return ($value === false || $value === '') ? $default : $value;
}

$db_driver = strtolower(configValue('DWA_DB_DRIVER', 'auto'));
$host = configValue('DWA_DB_HOST', '127.0.0.1');
$user = configValue('DWA_DB_USER', 'root');
$password = configValue('DWA_DB_PASSWORD', '');
$db_name = configValue('DWA_DB_NAME', 'supplier');
$sqlite_file = configValue('DWA_SQLITE_PATH', __DIR__ . DIRECTORY_SEPARATOR . 'supplier.sqlite');

$settings['delivery_API'] = configValue('DWA_DELIVERY_API', '');
$settings['sync_partner_restaurants'] = filter_var(
    configValue('DWA_SYNC_PARTNERS', 'true'),
    FILTER_VALIDATE_BOOLEAN
);

$settings['order_status'][1] = 'Поръчано';
$settings['order_status'][2] = 'В процес на доставка';
$settings['order_status'][3] = 'Доставено';
$settings['order_status'][4] = 'Отказано получаване';