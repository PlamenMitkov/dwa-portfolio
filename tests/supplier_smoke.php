<?php

$tempDatabase = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dwa-supplier-' . bin2hex(random_bytes(6)) . '.sqlite';
putenv('DWA_DB_DRIVER=sqlite');
putenv('DWA_SQLITE_PATH=' . $tempDatabase);
putenv('DWA_SYNC_PARTNERS=false');

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR . 'management.php';

class FailableRestaurantManagement extends restaurantManagement {
    public function rejectProductName($name) {
        $name = $this->DBH->quote($name);
        $this->DBH->exec(
            "CREATE TRIGGER reject_test_product BEFORE INSERT ON order_products " .
            "WHEN NEW.product_name = {$name} BEGIN SELECT RAISE(ABORT, 'test failure'); END"
        );
    }
}

function assertTrue($condition, $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$management = null;
try {
    $management = new FailableRestaurantManagement();
    assertTrue($management->getDatabaseMode() === 'sqlite', 'SQLite mode was not selected.');

    // One request can combine items from multiple partner restaurants.
    $created = $management->saveOrder(array(
        'orderId_restaurant' => 'PORTFOLIO-001',
        'orderer_restaurant' => 'bellissimo',
        'client' => 'Portfolio Client',
        'tel' => '0000000000',
        'address' => 'Demo address',
        'email' => 'demo@example.invalid',
        'total_price' => 100,
        'ordered_items' => array(
            array(
                'product_id' => 'P-1',
                'product_name' => 'Portfolio Pizza',
                'restaurant_code' => 'BEL',
                'quantity' => 1
            ),
            array(
                'product_id' => 'P-2',
                'product_name' => 'Partner Pasta',
                'restaurant_code' => 'POS',
                'quantity' => 1
            )
        )
    ));

    assertTrue(isset($created['status_code']) && $created['status_code'] === 200, 'Valid order was rejected.');
    assertTrue($created['discount_applied'] === true, 'Multi-restaurant discount was not applied.');

    $orders = $management->getOrders('Portfolio Pizza');
    assertTrue(count($orders) === 1, 'Saved order could not be searched by product name.');
    assertTrue((float) $orders[0]['total_price'] === 90.0, 'Discounted price was not persisted.');
    assertTrue(count($orders[0]['ordered_items']) === 2, 'Order items were not fully persisted.');

    $management->rejectProductName('TRIGGER-FAILURE');
    // The trigger simulates a database failure on the second line item.
    $rejected = $management->saveOrder(array(
        'orderId_restaurant' => 'PORTFOLIO-ROLLBACK',
        'client' => 'Rollback Client',
        'total_price' => 20,
        'ordered_items' => array(
            array(
                'product_id' => 'P-3',
                'product_name' => 'Persisted before failure',
                'restaurant_code' => 'BEL',
                'quantity' => 1
            ),
            array(
                'product_id' => 'P-4',
                'product_name' => 'TRIGGER-FAILURE',
                'restaurant_code' => 'BEL',
                'quantity' => 1
            )
        )
    ));

    assertTrue($rejected['status_code'] === 601, 'Database failure was reported as success.');
    assertTrue(count($management->getOrders('PORTFOLIO-ROLLBACK')) === 0, 'Partial order survived rollback.');

    $invalidQuantity = $management->saveOrder(array(
        'ordered_items' => array(array('product_name' => 'Invalid item', 'quantity' => 0))
    ));
    assertTrue($invalidQuantity['status_code'] === 601, 'Zero quantity was accepted.');

    echo "OK: supplier SQLite smoke tests passed\n";
} finally {
    unset($management);
    if (file_exists($tempDatabase)) {
        unlink($tempDatabase);
    }
}
