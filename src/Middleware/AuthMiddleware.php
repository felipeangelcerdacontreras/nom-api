<?php
namespace App\Middleware;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;
use Slim\Psr7\Response as SlimResponse;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Exception;

class AuthMiddleware {
    public function __invoke(Request $request, RequestHandler $handler): Response {
        $authHeader = $request->getHeaderLine('Authorization');

        if (!$authHeader) {
            return $this->unauthorizedResponse("Token no proporcionado.");
        }

        // El formato esperado es: Bearer <token>
        $token = str_replace('Bearer ', '', $authHeader);

        try {
            $secret = $_ENV['JWT_SECRET'] ?? 'M1K2KW3L4L560PO';
            // Decodificar el token usando la clave secreta y el algoritmo HS256
            $decoded = JWT::decode($token, new Key($secret, 'HS256'));

            // Inyectar los datos del usuario autenticado en los atributos del Request
            $request = $request->withAttribute('user', $decoded);
            
            return $handler->handle($request);
        } catch (Exception $e) {
            return $this->unauthorizedResponse("Token inválido o expirado. Motivo: " . $e->getMessage());
        }
    }

    private function unauthorizedResponse(string $message): Response {
        $response = new SlimResponse();
        $response->getBody()->write(json_encode([
            "status" => "error",
            "message" => $message
        ]));
        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(401);
    }
}