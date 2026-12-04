<?php

require_once('modules/APIwrapper.php');
require_once('modules/management.php');

class myAPI extends APIwrapper {

    public function __construct($request, $origin = '') {
        parent::__construct($request);
    }

    public function orders() {
        $supplierMgmt = new restaurantManagement();

        if ($this->method == 'GET') {
            $search = isset($this->args[0]) ? $this->args[0] : '';
            $response = $supplierMgmt->getOrders($search);
            $this->sendResponse($response, 200);
        } elseif ($this->method == 'POST') {
            $raw_input = file_get_contents("php://input");
            $response = $supplierMgmt->saveOrder($raw_input);
            $status = (isset($response['status_code']) && $response['status_code'] == 200) ? 200 : 400;
            $this->sendResponse($response, $status);
        } else {
            $response = array('status_code' => 405, 'status_message' => 'Непозволен HTTP метод!');
            $this->sendResponse($response, 405);
        }
    }
}

if (isset($_REQUEST['request'])) {
    // Apache/.htaccess requests use the named request parameter.
    $request_param = $_REQUEST['request'];
} elseif (isset($_SERVER['PATH_INFO'])) {
    $request_param = trim($_SERVER['PATH_INFO'], '/');
} else {
    // PHP's built-in server routes the request through this file and keeps the path in REQUEST_URI.
    $request_path = parse_url(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '', PHP_URL_PATH);
    $request_param = trim($request_path, '/');
}

try {
    $api = new myAPI($request_param);
    $api->processRequest();
} catch (Throwable $e) {
    error_log('Supplier API startup failed: ' . $e->getMessage());
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array(
        'code' => 503,
        'short_msg' => 'Database configuration unavailable. Check the server log and DWA_DB_* settings.'
    ), JSON_UNESCAPED_UNICODE);
}

?>
