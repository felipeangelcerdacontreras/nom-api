<?php
namespace App\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use App\Database;
use Firebase\JWT\JWT;

class AuthController {
    public function login(Request $request, Response $response): Response {
        // Forzamos lectura directa del buffer global para evitar fallos de lectura en PHP 7.2
        $rawBody = file_get_contents('php://input');
        $data = json_decode($rawBody, true);

        // Asignación segura de variables
        $correo = isset($data['correo']) ? $data['correo'] : '';
        $password = isset($data['password']) ? $data['password'] : '';
        $passwordPlano = "password123";
        // Esto genera la cadena de 60 caracteres lista para guardarse en la BD
        //$passwordHashed = password_hash($passwordPlano, PASSWORD_BCRYPT); generar contraseñas 
        //var_dump($passwordHashed);
        if (empty($correo) || empty($password)) {
            return $this->jsonResponse($response, ["message" => "Correo y contraseña requeridos"], 400);
        }

        $db = Database::getConnection();
        
        // Buscamos al usuario por correo verificando que esté activo (activo = 1)
        $stmt = $db->prepare("SELECT * FROM usuarios_admin WHERE correo = ? AND activo = 1");
        $stmt->execute([$correo]);
        $user = $stmt->fetch();

        // Validamos la contraseña usando tu columna exacta: password_hash
        if (!$user || !password_verify($password, $user['password_hash'])) {
            return $this->jsonResponse($response, ["message" => "Credenciales inválidas"], 401);
        }

        // Actualizamos de forma opcional su último acceso (columna: ultimo_acceso)
        $updateAcceso = $db->prepare("UPDATE usuarios_admin SET ultimo_acceso = NOW() WHERE id = ?");
        $updateAcceso->execute([$user['id']]);

        $secret = $_ENV['JWT_SECRET'] ?? 'M1K2KW3L4L560PO';
        
        // Mapeamos el Payload usando los nombres reales de tus columnas
        $payload = [
            "id" => $user['id'],
            "nombre" => $user['nombre'],
            "correo" => $user['correo'],
            "rol" => $user['rol'],          // 'superadmin' o 'admin'
            "empresa_id" => $user['empresa_id'], // Columna real de tu BD
            "exp" => time() + (3600 * 8)    // Expiración en 8 horas
        ];

        $jwt = JWT::encode($payload, $secret, 'HS256');

        return $this->jsonResponse($response, [
            "status" => "success",
            "token" => $jwt,
            "user" => [
                "id" => $user['id'],
                "nombre" => $user['nombre'],
                "correo" => $user['correo'],
                "rol" => $user['rol'],
                "empresa_id" => $user['empresa_id']
            ]
        ]);
    }

    public function me(Request $request, Response $response): Response {
        // Retorna los datos que decodificó previamente el AuthMiddleware
        $user = $request->getAttribute('user');
        return $this->jsonResponse($response, ["status" => "success", "user" => $user]);
    }

    private function jsonResponse(Response $response, array $data, int $status = 200): Response {
        $response->getBody()->write(json_encode($data));
        return $response->withHeader('Content-Type', 'application/json')->withStatus($status);
    }
}