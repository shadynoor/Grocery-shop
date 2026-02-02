<?php
declare(strict_types=1);

namespace App\Http;

final class Router {
  private array $routes = [];
  public function get(string $path, $handler): void { $this->routes['GET'][$path] = $handler; }
  public function post(string $path, $handler): void { $this->routes['POST'][$path] = $handler; }
  public function put(string $path, $handler): void { $this->routes['PUT'][$path] = $handler; }
  public function delete(string $path, $handler): void { $this->routes['DELETE'][$path] = $handler; }
  public function dispatch(): void {
    $method = $_SERVER['REQUEST_METHOD'];
    $uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';
    $table = $this->routes[$method] ?? [];
    foreach ($table as $pattern => $handler) {
      $re = '@^' . preg_replace('@\{([^/]+)\}@', '([^/]+)', $pattern) . '$@';
      if (preg_match($re, $uri, $m)) {
        array_shift($m);
        $args = $m;
        $result = is_callable($handler) ? $handler(...$args) : (new $handler[0])->{$handler[1]}(...$args);
        echo json_encode($result);
        return;
      }
    }
    http_response_code(404);
    echo json_encode(['error' => 'not_found']);
  }
}
