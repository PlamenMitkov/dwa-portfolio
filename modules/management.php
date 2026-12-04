<?php

class restaurantManagement {

    protected $DBH;
    protected $settings = array();
    protected $is_sqlite = false;

    public function __construct() {
        require_once(dirname(__DIR__) . '/config.php');
        $this->settings = isset($settings) ? $settings : array();

        $driver = isset($db_driver) ? $db_driver : 'auto';
        if (!in_array($driver, array('auto', 'mysql', 'sqlite'), true)) {
            throw new RuntimeException('Unsupported DWA_DB_DRIVER. Use auto, mysql, or sqlite.');
        }

        if ($driver === 'sqlite') {
            $this->initSqliteFallback($sqlite_file);
            return;
        }

        if (!extension_loaded('mysqli')) {
            if ($driver === 'mysql') {
                throw new RuntimeException('MySQL mode requires the mysqli PHP extension.');
            }
            $this->initSqliteFallback($sqlite_file);
            return;
        }

        mysqli_report(MYSQLI_REPORT_OFF);
        $connection = @new mysqli($host, $user, $password, $db_name);
        if (!$connection || $connection->connect_error) {
            if ($driver === 'mysql') {
                throw new RuntimeException(
                    'Unable to connect to MySQL. Check DWA_DB_HOST, DWA_DB_NAME, DWA_DB_USER, and DWA_DB_PASSWORD.'
                );
            }
            $this->initSqliteFallback($sqlite_file);
            return;
        }

        $this->DBH = $connection;
        $this->DBH->set_charset('utf8mb4');
        $this->is_sqlite = false;
    }

    private function initSqliteFallback($sqlite_file = null) {
        $this->is_sqlite = true;
        $sqlite_file = $sqlite_file ?: dirname(__DIR__) . '/supplier.sqlite';

        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            throw new RuntimeException('SQLite mode requires the pdo_sqlite PHP extension.');
        }

        $directory = dirname($sqlite_file);
        if (!is_dir($directory) || !is_writable($directory)) {
            throw new RuntimeException('SQLite cannot be created in the configured DWA_SQLITE_PATH directory.');
        }

        try {
            $this->DBH = new PDO('sqlite:' . $sqlite_file);
            $this->DBH->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->DBH->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            $this->DBH->exec("
                CREATE TABLE IF NOT EXISTS `orders` (
                    `Id_order_SPL` INTEGER PRIMARY KEY AUTOINCREMENT,
                    `Id_order_RSNT` VARCHAR(50) NOT NULL,
                    `main_restaurant` VARCHAR(255) NOT NULL,
                    `order_date` DATETIME DEFAULT CURRENT_TIMESTAMP,
                    `delivery_time` VARCHAR(50) NOT NULL,
                    `customer_firstname` VARCHAR(255) NOT NULL,
                    `customer_lastname` VARCHAR(255) NOT NULL,
                    `phone` VARCHAR(50) NOT NULL,
                    `address` VARCHAR(255) NOT NULL,
                    `email` VARCHAR(255) NOT NULL,
                    `price` REAL NOT NULL,
                    `order_status` INTEGER NOT NULL DEFAULT 1
                );
                CREATE TABLE IF NOT EXISTS `order_products` (
                    `id` INTEGER PRIMARY KEY AUTOINCREMENT,
                    `Id_order_SPL` INTEGER NOT NULL,
                    `product_Id` VARCHAR(255) NOT NULL,
                    `product_name` VARCHAR(255) NOT NULL,
                    `Id_restaurant` INTEGER DEFAULT 0,
                    `quantity` INTEGER NOT NULL,
                    `notes` VARCHAR(255) DEFAULT '',
                    `restaurant_code` VARCHAR(50) DEFAULT ''
                );
                CREATE TABLE IF NOT EXISTS `restaurant` (
                    `Id` INTEGER PRIMARY KEY AUTOINCREMENT,
                    `restaurant_name` VARCHAR(255) NOT NULL,
                    `restaurant_code` VARCHAR(50) NOT NULL,
                    `address` VARCHAR(255) NOT NULL,
                    `phone` VARCHAR(50) NOT NULL,
                    `contact_person` VARCHAR(255) NOT NULL,
                    `service_API` VARCHAR(255) NOT NULL
                );
                INSERT OR IGNORE INTO `restaurant` (`Id`, `restaurant_name`, `restaurant_code`, `address`, `phone`, `contact_person`, `service_API`) VALUES
                (1, 'Bellissimo Demo', 'BEL', 'Demo address 1', '0000000001', 'Demo Manager', 'http://127.0.0.1:8081/api'),
                (2, 'Vidov Demo', 'VID', 'Demo address 2', '0000000002', 'Demo Manager', 'http://127.0.0.1:8082/api'),
                (3, 'Positano Demo', 'POS', 'Demo address 3', '0000000003', 'Demo Manager', 'http://127.0.0.1:8083/api');
            ");
        } catch (Throwable $e) {
            throw new RuntimeException(
                'SQLite database initialization failed. Check DWA_SQLITE_PATH and directory permissions.',
                0,
                $e
            );
        }
    }

    public function getDatabaseMode() {
        return $this->is_sqlite ? 'sqlite' : 'mysql';
    }

    public function getOrders($search = '') {
        $search = trim($search);
        $orders = array();

        if ($this->is_sqlite) {
            $sql = 'SELECT Id_order_SPL as orderId, Id_order_RSNT as orderId_restaurant,
                        main_restaurant as orderer_restaurant,
                        order_date, delivery_time,
                        (customer_firstname || " " || customer_lastname) as client,
                        phone as tel, address, email,
                        price as total_price,
                        order_status as status
                    FROM `orders`';

            if (!empty($search)) {
                $sql .= ' WHERE Id_order_SPL = :search_exact
                          OR Id_order_RSNT LIKE :search_like
                          OR order_date LIKE :search_like
                          OR (customer_firstname || " " || customer_lastname) LIKE :search_like
                          OR Id_order_SPL IN (
                              SELECT Id_order_SPL FROM order_products WHERE product_name LIKE :search_like
                          )';
                $stmt = $this->DBH->prepare($sql);
                $stmt->execute(array(
                    ':search_exact' => $search,
                    ':search_like' => '%' . $search . '%'
                ));
            } else {
                $stmt = $this->DBH->query($sql);
            }

            if ($stmt) {
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                foreach ($rows as $zapis) {
                    $zapis['status_label'] = isset($this->settings['order_status'][$zapis['status']])
                        ? $this->settings['order_status'][$zapis['status']]
                        : 'Статус ' . $zapis['status'];

                    // Продукти за поръчката
                    $sql_prod = 'SELECT op.product_Id as product_id, op.product_name,
                                        COALESCE(r.restaurant_name, op.restaurant_code) as restaurant_name,
                                        op.restaurant_code,
                                        op.quantity, op.notes
                                 FROM order_products op
                                 LEFT JOIN restaurant r ON (op.Id_restaurant = r.Id OR op.restaurant_code = r.restaurant_code)
                                 WHERE op.Id_order_SPL = ?';
                    $stmt_prod = $this->DBH->prepare($sql_prod);
                    $stmt_prod->execute(array($zapis['orderId']));
                    $zapis['ordered_items'] = $stmt_prod->fetchAll(PDO::FETCH_ASSOC);
                    $orders[] = $zapis;
                }
            }
        } else {
            // MySQL режим
            $table_name = 'orders';
            $chk = $this->DBH->query("SHOW TABLES LIKE 'orders'");
            if (!$chk || $chk->num_rows == 0) {
                $table_name = '`order`';
            }

            $sql = "SELECT Id_order_SPL as orderId, Id_order_RSNT as orderId_restaurant,
                        main_restaurant as orderer_restaurant,
                        order_date, delivery_time,
                        concat(customer_firstname, ' ', customer_lastname) as client,
                        phone as tel, address, email,
                        price as total_price,
                        order_status as status
                    FROM $table_name";

            if (!empty($search)) {
                $escaped = $this->DBH->real_escape_string($search);
                $sql .= " WHERE Id_order_SPL = '$escaped'
                          OR Id_order_RSNT LIKE '%$escaped%'
                          OR order_date LIKE '%$escaped%'
                          OR concat(customer_firstname, ' ', customer_lastname) LIKE '%$escaped%'
                          OR Id_order_SPL IN (
                              SELECT Id_order_SPL FROM order_products WHERE product_name LIKE '%$escaped%'
                          )";
            }

            $result = $this->DBH->query($sql);
            if ($result) {
                while ($zapis = $result->fetch_assoc()) {
                    $zapis['status_label'] = isset($this->settings['order_status'][$zapis['status']])
                        ? $this->settings['order_status'][$zapis['status']]
                        : 'Статус ' . $zapis['status'];

                    $sql_prod = 'SELECT op.product_Id as product_id, op.product_name,
                                        COALESCE(r.restaurant_name, op.restaurant_code) as restaurant_name,
                                        op.restaurant_code,
                                        op.quantity, op.notes
                                 FROM order_products op
                                 LEFT JOIN restaurant r ON (op.Id_restaurant = r.Id OR op.restaurant_code = r.restaurant_code)
                                 WHERE op.Id_order_SPL = "' . intval($zapis['orderId']) . '"';
                    $result_OI = $this->DBH->query($sql_prod);
                    $zapis['ordered_items'] = array();
                    if ($result_OI) {
                        while ($zapis_OI = $result_OI->fetch_assoc()) {
                            $zapis['ordered_items'][] = $zapis_OI;
                        }
                    }
                    $orders[] = $zapis;
                }
            }
        }

        return $orders;
    }

    public function saveOrder($json_data) {
        $data = is_array($json_data) ? $json_data : json_decode($json_data, true);
        if (!$data || !isset($data['ordered_items']) || empty($data['ordered_items'])) {
            return array('status_code' => 601, 'status_message' => 'Невалидни данни за поръчката!');
        }

        foreach ($data['ordered_items'] as $item) {
            if (!is_array($item) || !isset($item['quantity']) || intval($item['quantity']) < 1) {
                return array(
                    'status_code' => 601,
                    'status_message' => 'Всеки продукт трябва да има положително цяло количество.'
                );
            }
        }

        $orderId_rsnt = isset($data['orderId_restaurant']) ? $data['orderId_restaurant'] : ('ORD-' . time());
        $orderer_rsnt = isset($data['orderer_restaurant']) ? $data['orderer_restaurant'] : 'Unknown';
        $delivery_time = isset($data['delivery_time']) ? $data['delivery_time'] : date('Y-m-d H:i:s', time() + 3600);
        $client = isset($data['client']) ? trim($data['client']) : 'Guest Customer';
        $tel = isset($data['tel']) ? $data['tel'] : '';
        $address = isset($data['address']) ? $data['address'] : '';
        $email = isset($data['email']) ? $data['email'] : '';
        $total_price = isset($data['total_price']) ? floatval($data['total_price']) : 0;
        $status = 1;

        $clientParts = explode(' ', $client, 2);
        $fname = $clientParts[0];
        $lname = isset($clientParts[1]) ? $clientParts[1] : '';

        // Проверка за отстъпка при комбинирана поръчка от повече от един ресторант (изискване по задание)
        $restaurants_in_order = array();
        foreach ($data['ordered_items'] as $item) {
            $rcode = isset($item['restaurant_code']) ? $item['restaurant_code'] : '';
            if ($rcode) {
                $restaurants_in_order[$rcode] = true;
            }
        }
        $discount_applied = false;
        if (count($restaurants_in_order) > 1 && $total_price > 0) {
            // 10% отстъпка за комбинирана доставка между партньорски ресторанти
            $total_price = round($total_price * 0.90, 2);
            $discount_applied = true;
        }

        $id_order_SPL = 0;

        // The order header and all line items form one database transaction.
        try {
            if ($this->is_sqlite) {
                $this->DBH->beginTransaction();

                $sql = 'INSERT INTO `orders` (Id_order_RSNT, main_restaurant, delivery_time, customer_firstname, customer_lastname, phone, address, email, price, order_status)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
                $stmt = $this->DBH->prepare($sql);
                $stmt->execute(array($orderId_rsnt, $orderer_rsnt, $delivery_time, $fname, $lname, $tel, $address, $email, $total_price, $status));
                $id_order_SPL = $this->DBH->lastInsertId();

                $sql_prod = 'INSERT INTO order_products (Id_order_SPL, product_Id, product_name, Id_restaurant, restaurant_code, quantity, notes)
                             VALUES (?, ?, ?, ?, ?, ?, ?)';
                $stmt_prod = $this->DBH->prepare($sql_prod);

                foreach ($data['ordered_items'] as $item) {
                    $pid = isset($item['product_id']) ? $item['product_id'] : '0';
                    $pname = isset($item['product_name']) ? $item['product_name'] : '';
                    $rcode = isset($item['restaurant_code']) ? $item['restaurant_code'] : '';
                    $qty = intval($item['quantity']);
                    $notes = isset($item['notes']) ? $item['notes'] : '';

                    $rid = 0;
                    $stmt_r = $this->DBH->prepare("SELECT Id FROM restaurant WHERE restaurant_code = ? LIMIT 1");
                    $stmt_r->execute(array($rcode));
                    $r_row = $stmt_r->fetch();
                    if ($r_row) {
                        $rid = $r_row['Id'];
                    }

                    $stmt_prod->execute(array($id_order_SPL, $pid, $pname, $rid, $rcode, $qty, $notes));
                }
                $this->DBH->commit();
            } else {
                $this->DBH->begin_transaction();

                $table_name = 'orders';
                $chk = $this->DBH->query("SHOW TABLES LIKE 'orders'");
                if (!$chk || $chk->num_rows == 0) {
                    $table_name = '`order`';
                }

                $sql = "INSERT INTO $table_name (id_order_RSNT, main_restaurant, delivery_time, customer_firstname, customer_lastname, phone, address, email, price, order_status)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt = $this->DBH->prepare($sql);
                if (!$stmt) {
                    throw new RuntimeException('Could not prepare the order insert.');
                }
                $stmt->bind_param('ssssssssdi', $orderId_rsnt, $orderer_rsnt, $delivery_time,
                    $fname, $lname, $tel, $address, $email, $total_price, $status);
                if (!$stmt->execute()) {
                    throw new RuntimeException('Could not insert the order.');
                }

                $id_order_SPL = $this->DBH->insert_id;

                $sql_prod = 'INSERT INTO order_products (Id_order_SPL, product_Id, product_name, Id_restaurant, restaurant_code, quantity, notes)
                             VALUES (?, ?, ?, ?, ?, ?, ?)';
                $stmt_prod = $this->DBH->prepare($sql_prod);
                if (!$stmt_prod) {
                    throw new RuntimeException('Could not prepare the order item insert.');
                }

                foreach ($data['ordered_items'] as $item) {
                    $pid = strval(isset($item['product_id']) ? $item['product_id'] : '0');
                    $pname = isset($item['product_name']) ? $item['product_name'] : '';
                    $rcode = isset($item['restaurant_code']) ? $item['restaurant_code'] : '';
                    $qty = intval($item['quantity']);
                    $notes = isset($item['notes']) ? $item['notes'] : '';

                    $rid = 0;
                    $res_r = $this->DBH->query("SELECT Id FROM restaurant WHERE restaurant_code = '" . $this->DBH->real_escape_string($rcode) . "' LIMIT 1");
                    if ($res_r && $row_r = $res_r->fetch_assoc()) {
                        $rid = intval($row_r['Id']);
                    }

                    $stmt_prod->bind_param('issisis', $id_order_SPL, $pid, $pname, $rid, $rcode, $qty, $notes);
                    if (!$stmt_prod->execute()) {
                        throw new RuntimeException('Could not insert an order item.');
                    }
                }
                $this->DBH->commit();
            }
        } catch (Throwable $e) {
            if ($this->is_sqlite && $this->DBH->inTransaction()) {
                $this->DBH->rollBack();
            } elseif (!$this->is_sqlite) {
                $this->DBH->rollback();
            }
            error_log('Order storage failed: ' . $e->getMessage());
            return array(
                'status_code' => 601,
                'status_message' => 'Поръчката не е съхранена. Не са записани частични данни.'
            );
        }

        // =========================================================================
        // РАЗПРЕДЕЛЕНА КОМУНИКАЦИЯ (DISTRIBUTED WORKFLOW):
        // Ако в поръчаните продукти има такива от други ресторанти,
        // доставчикът се свързва чрез cURL към тяхното API и предава
        // частта от поръчката, която касае конкретния ресторант.
        // =========================================================================
        // Remote delivery is best-effort after the local order has committed.
        $partner_notifications = $this->settings['sync_partner_restaurants']
            ? $this->notifyPartnerRestaurants($id_order_SPL, $data)
            : array();

        return array(
            'status_code' => 200,
            'status_message' => 'Поръчката е приета успешно!',
            'OrderId' => 'order#' . time() . '-' . $id_order_SPL,
            'id_order_SPL' => $id_order_SPL,
            'discount_applied' => $discount_applied,
            'partner_sync' => $partner_notifications
        );
    }

    /**
     * Изпращане на частта от поръчката до съответните ресторанти през техните Service API интерфейси
     */
    protected function notifyPartnerRestaurants($id_order_SPL, $data) {
        $results = array();

        if (!function_exists('curl_init')) {
            return array('status' => 'warning', 'note' => 'cURL is unavailable; all items were saved locally.');
        }

        // Групиране на продуктите по код на ресторанта
        $items_by_restaurant = array();
        foreach ($data['ordered_items'] as $item) {
            $rcode = isset($item['restaurant_code']) ? trim($item['restaurant_code']) : '';
            if (!empty($rcode)) {
                $items_by_restaurant[$rcode][] = $item;
            }
        }

        foreach ($items_by_restaurant as $rcode => $items) {
            // Намиране на адреса на API на ресторанта
            $service_url = '';
            $rname = $rcode;

            if ($this->is_sqlite) {
                $stmt = $this->DBH->prepare("SELECT restaurant_name, service_API FROM restaurant WHERE restaurant_code = ? LIMIT 1");
                $stmt->execute(array($rcode));
                if ($row = $stmt->fetch()) {
                    $service_url = $row['service_API'];
                    $rname = $row['restaurant_name'];
                }
            } else {
                $res = $this->DBH->query("SELECT restaurant_name, service_API FROM restaurant WHERE restaurant_code = '" . $this->DBH->real_escape_string($rcode) . "' LIMIT 1");
                if ($res && $row = $res->fetch_assoc()) {
                    $service_url = $row['service_API'];
                    $rname = $row['restaurant_name'];
                }
            }

            // Ако има въведен service_API и не е празен
            if (!empty($service_url) && filter_var($service_url, FILTER_VALIDATE_URL)) {
                $target_endpoint = rtrim($service_url, '/') . '/orders';
                $payload = array(
                    'orderId' => 'SPL-' . $id_order_SPL,
                    'orderId_restaurant' => isset($data['orderId_restaurant']) ? $data['orderId_restaurant'] : '',
                    'order_date' => date('Y-m-d H:i:s'),
                    'delivery_time' => isset($data['delivery_time']) ? $data['delivery_time'] : '',
                    'client' => isset($data['client']) ? $data['client'] : '',
                    'tel' => isset($data['tel']) ? $data['tel'] : '',
                    'address' => isset($data['address']) ? $data['address'] : '',
                    'email' => isset($data['email']) ? $data['email'] : '',
                    'ordered_items' => $items
                );

                $ch = curl_init();
                curl_setopt($ch, CURLOPT_URL, $target_endpoint);
                curl_setopt($ch, CURLOPT_POST, 1);
                curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/json; charset=utf-8'));
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE));
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
                curl_setopt($ch, CURLOPT_CONNECTTIMEOUT_MS, 1000);
                curl_setopt($ch, CURLOPT_TIMEOUT, 3);

                $response = curl_exec($ch);
                $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $err = curl_error($ch);
                curl_close($ch);

                if ($response && ($http_code == 200 || $http_code == 201)) {
                    $results[$rcode] = array(
                        'status' => 'success',
                        'restaurant' => $rname,
                        'endpoint' => $target_endpoint,
                        'items_count' => count($items),
                        'remote_response' => json_decode($response, true)
                    );
                } else {
                    $results[$rcode] = array(
                        'status' => 'warning',
                        'restaurant' => $rname,
                        'endpoint' => $target_endpoint,
                        'error_message' => $err ? $err : 'HTTP ' . $http_code,
                        'note' => 'Поръчката е записана в доставчика, но отдалеченият ресторант не е достъпен на посочения URL.'
                    );
                }
            } else {
                $results[$rcode] = array(
                    'status' => 'saved_locally',
                    'restaurant' => $rname,
                    'note' => 'Записано в базата данни на доставчика (няма конфигуриран външен URL).'
                );
            }
        }

        return $results;
    }
}
?>