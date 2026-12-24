<?php

declare(strict_types=1);

namespace FinTrack\Http;

use FinTrack\Http\Middleware\SecurityMiddleware;
use FinTrack\Support\ErrorHandler;
use FinTrack\Support\HttpException;
use Throwable;

final class Router
{
    /**
     * @var list<array{method: string, regex: string, names: list<string>, handler: callable}>
     */
    private array $routes = [];

    public function __construct(
        private readonly ErrorHandler $errorHandler = new ErrorHandler(),
        private readonly SecurityMiddleware $securityMiddleware = new SecurityMiddleware()
    ) {
    }

    public function get(string $pattern, callable $handler): void
    {
        $this->add('GET', $pattern, $handler);
    }

    public function post(string $pattern, callable $handler): void
    {
        $this->add('POST', $pattern, $handler);
    }

    public function put(string $pattern, callable $handler): void
    {
        $this->add('PUT', $pattern, $handler);
    }

    public function patch(string $pattern, callable $handler): void
    {
        $this->add('PATCH', $pattern, $handler);
    }

    public function delete(string $pattern, callable $handler): void
    {
        $this->add('DELETE', $pattern, $handler);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function dispatch(string $method, string $requestTarget, array $context = []): Response
    {
        try {
            $method = strtoupper($method);

            if (preg_match('/\A[A-Z]+\z/', $method) !== 1) {
                throw new HttpException(400, 'The request method is invalid.');
            }

            $path = parse_url($requestTarget, PHP_URL_PATH);

            if (!is_string($path) || $path === '' || $path[0] !== '/') {
                throw new HttpException(400, 'The request path is invalid.');
            }

            $matchingPath = [];

            foreach ($this->routes as $route) {
                if (preg_match($route['regex'], $path, $matches) !== 1) {
                    continue;
                }

                $matchingPath[] = $route;
            }

            if ($matchingPath === []) {
                throw new HttpException(404, 'The requested resource was not found.');
            }

            $route = null;

            foreach ($matchingPath as $candidate) {
                if ($candidate['method'] === $method || ($method === 'HEAD' && $candidate['method'] === 'GET')) {
                    $route = $candidate;
                    break;
                }
            }

            if ($route === null) {
                $allowedMethods = array_map(
                    static fn (array $candidate): string => $candidate['method'],
                    $matchingPath
                );

                if (in_array('GET', $allowedMethods, true)) {
                    $allowedMethods[] = 'HEAD';
                }

                $allowedMethods = array_values(array_unique($allowedMethods));
                sort($allowedMethods);

                throw new HttpException(405, 'The request method is not allowed.');
            }

            if (!in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
                $session = $context['session'] ?? [];
                $sessionToken = is_array($session) ? ($session['csrf_token'] ?? null) : null;
                $requestToken = $context['csrf_request_token'] ?? null;
                $this->securityMiddleware->assertCsrfToken(
                    $method,
                    is_string($sessionToken) ? $sessionToken : null,
                    is_string($requestToken) ? $requestToken : null
                );
            }

            preg_match($route['regex'], $path, $matches);
            $parameters = [];

            foreach ($route['names'] as $name) {
                $parameters[$name] = rawurldecode($matches[$name]);
            }

            $response = ($route['handler'])($parameters, $context);

            if (!$response instanceof Response) {
                throw new \UnexpectedValueException('Route handlers must return an HTTP response.');
            }

            if ($method === 'HEAD') {
                return new Response($response->status(), $response->headers(), '');
            }

            return $response;
        } catch (Throwable $exception) {
            $response = $this->errorHandler->toResponse($exception);

            if ($exception instanceof HttpException && $exception->statusCode() === 405 && isset($allowedMethods)) {
                return new Response($response->status(), array_merge(
                    $response->headers(),
                    ['Allow' => implode(', ', $allowedMethods)]
                ), $response->body());
            }

            return $response;
        }
    }

    private function add(string $method, string $pattern, callable $handler): void
    {
        if ($pattern === '' || $pattern[0] !== '/') {
            throw new \InvalidArgumentException('Route patterns must start with a slash.');
        }

        preg_match_all('/\{([A-Za-z][A-Za-z0-9_]*)\}/', $pattern, $tokens, PREG_OFFSET_CAPTURE);
        $regex = '';
        $offset = 0;
        $names = [];

        foreach ($tokens[0] as $index => [$token, $position]) {
            $regex .= preg_quote(substr($pattern, $offset, $position - $offset), '~');
            $name = $tokens[1][$index][0];

            if (in_array($name, $names, true)) {
                throw new \InvalidArgumentException('Route parameter names must be unique.');
            }

            $names[] = $name;
            $regex .= '(?P<' . $name . '>[^/]+)';
            $offset = $position + strlen($token);
        }

        $regex .= preg_quote(substr($pattern, $offset), '~');
        $compiledRegex = '~\A' . $regex . '\z~D';

        foreach ($this->routes as $route) {
            if ($route['method'] === $method && $route['regex'] === $compiledRegex) {
                throw new \InvalidArgumentException('A route for this method and pattern already exists.');
            }
        }

        $this->routes[] = [
            'method' => $method,
            'regex' => $compiledRegex,
            'names' => $names,
            'handler' => $handler,
        ];
    }
}
