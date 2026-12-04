<?php


abstract class APIwrapper {
    /**
     * Property: method
     * The HTTP method this request was made in, either GET, POST, PUT or DELETE
     */
    protected $method = '';
    /**
     * Property: endpoint
     * The Model requested in the URI. eg: /files
     */
    protected $endpoint = '';
    /**
     * Property: action
     * An optional additional descriptor about the endpoint, used for things that can
     * not be handled by the basic methods. eg: /files/process
     */
    protected $action = '';
    /**
     * Property: args
     * Any additional URI components after the endpoint and action have been removed, in our
     * case, an integer ID for the resource. eg: /<endpoint>/_<action>/<arg0>/<arg1>
     * or /<endpoint>/<arg0>
     */
    protected $args = Array();
    /**
     * Property: file
     * Stores the input of the PUT request
     */
     protected $file = Null;

    /**
     * Constructor: __construct
     * Allow for CORS, assemble and pre-process the data
     */
    public function __construct($request) {

        header("Access-Control-Allow-Origin:*");
        header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
		header('Access-Control-Allow-Headers: Content-Type, Content-Range, Content-Disposition, Content-Description');
        header("Content-Type: application/json; charset=utf-8");

        $this->args = explode('/', rtrim($request, '/'));
        $this->endpoint = array_shift($this->args);
        if (!empty($this->args) and ('_' == substr($this->args[0], 0, 1))) {
            $this->action = array_shift($this->args);
        }

        $this->method = $_SERVER['REQUEST_METHOD'];
        if ($this->method == 'OPTIONS') {
            $this->sendResponse(array(), 204);
            exit;
        }
        if ($this->method == 'POST' && array_key_exists('HTTP_X_HTTP_METHOD', $_SERVER)) {
            if ($_SERVER['HTTP_X_HTTP_METHOD'] == 'DELETE') {
                $this->method = 'DELETE';
            } else if ($_SERVER['HTTP_X_HTTP_METHOD'] == 'PUT') {
                $this->method = 'PUT';
            } else {
                throw new Exception("Unexpected Header");
            }
        }

        switch($this->method) {
	        case 'DELETE':
	        case 'POST':
	            $this->request = $this->_cleanInputs($_POST);
	            break;
	        case 'GET':
	            $this->request = $this->_cleanInputs($_GET);
	            break;
	        case 'PUT':
	            $this->request = $this->_cleanInputs($_GET);
	            $this->file = file_get_contents("php://input");
	            break;
	        default:
	            // $this->sendResponse('Invalid Method', 405);
	            break;
        }
    } // end of constructor


    public function processRequest() {
        if (method_exists($this, $this->endpoint)) {
            $this->{$this->endpoint}($this->args);
        } else {
            $this->sendResponse(array("code" => 404, "short_msg" => 'Unsupported endpoint'), 404);
        }
    }

    public function sendResponse($data, $status = 200) {
        header("HTTP/1.1 " . $status . " " . $this->_requestStatus($status));
        print json_encode($data, JSON_UNESCAPED_UNICODE);
    }

    private function _cleanInputs($data) {
        $clean_input = Array();
        if (is_array($data)) {
            foreach ($data as $k => $v) {
                $clean_input[$k] = $this->_cleanInputs($v);
            }
        } else {
            $clean_input = trim(strip_tags($data));
        }
        return $clean_input;
    }

    private function _requestStatus($code) {
        $status = array(
            201 => 'Created',
            204 => 'No Content',
            200 => 'OK',
            400 => 'Bad Request',
            404 => 'Not Found',
            405 => 'Method Not Allowed',
            500 => 'Internal Server Error',
            503 => 'Service Unavailable',
        );
        return isset($status[$code]) ? $status[$code] : $status[500];
    }
} // end of class




?>