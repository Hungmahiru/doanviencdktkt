<?php
class Router {
    private $routes = [];
    private $notFoundCallback;
    
    public function add($method, $path, $callback) {
        $this->routes[] = [
            'method' => strtoupper($method),
            'path' => $path,
            'callback' => $callback
        ];
    }
    
    public function get($path, $callback) {
        $this->add('GET', $path, $callback);
    }
    
    public function post($path, $callback) {
        $this->add('POST', $path, $callback);
    }
    
    public function dispatch() {
        $requestMethod = $_SERVER['REQUEST_METHOD'];
        $requestUri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
        $requestUri = Encrypt::decryptPath($requestUri);
        
        foreach ($this->routes as $route) {
            if ($route['method'] === $requestMethod && $this->matchPath($route['path'], $requestUri)) {
                call_user_func($route['callback']);
                return;
            }
        }
        
        if ($this->notFoundCallback) {
            call_user_func($this->notFoundCallback);
        } else {
            http_response_code(404);
            echo "404 Not Found";
        }
    }
    
    private function matchPath($routePath, $requestUri) {
        $routePath = preg_replace('/\{[^\}]+\}/', '([^/]+)', $routePath);
        return preg_match('#^' . $routePath . '$#', $requestUri);
    }
    
    public function notFound($callback) {
        $this->notFoundCallback = $callback;
    }
}

