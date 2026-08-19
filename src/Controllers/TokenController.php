<?php
namespace App\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use App\Database;

class TokenController extends BaseController {

    /**
     * POST /api/token/validar
     * Valida el token del empleado cruzándolo con la tabla empresas para InfoView
     */
    public function validar(Request $request, Response $response): Response {
        // En Slim, podemos leer parsed body directamente o forzar el stream por compatibilidad
        $data = $request->getParsedBody();
        if (empty($data)) {
            $rawBody = file_get_contents('php://input');
            $data = json_decode($rawBody, true);
        }

        $codigo = isset($data['codigo']) ? trim($data['codigo']) : '';

        if (empty($codigo)) {
            return $this->jsonResponse($response, null, [
                "status" => 400,
                "meta" => ["message" => "El código del token es requerido"]
            ]);
        }

        $db = Database::getConnection();
        
        // Hacemos un INNER JOIN con empresas para obtener nombre, empleados y plan reales
        $sql = "SELECT 
                    t.id AS token_id,
                    t.codigo,
                    t.usos_max,
                    t.usos_actuales,
                    t.activo,
                    e.id AS empresa_id,
                    e.nombre AS empresa,
                    e.empleados,
                    e.plan
                FROM tokens t
                INNER JOIN empresas e ON t.empresa_id = e.id
                WHERE t.codigo = ? AND t.activo = 1 AND e.activo = 1
                LIMIT 1";

        $stmt = $db->prepare($sql);
        $stmt->execute([$codigo]);
        $token = $stmt->fetch();

        if (!$token) {
            return $this->jsonResponse($response, null, [
                "status" => 404,
                "meta" => ["message" => "Token inexistente, inactivo o la empresa fue dada de baja"]
            ]);
        }

        // Casteo explícito a entero para erradicar por completo los NaN en React
        $usos_max = (int)$token['usos_max'];
        $usos_actuales = (int)$token['usos_actuales'];
        $empleados = (int)$token['empleados'];

        if ($usos_actuales >= $usos_max) {
            return $this->jsonResponse($response, null, [
                "status" => 400,
                "meta" => ["message" => "El token ha alcanzado su límite máximo de usos"]
            ]);
        }

        // Armamos la respuesta exacta que tu interfaz 'TokenValidacion' de React espera
        $payload = [
            "valido"        => true,
            "token_id"      => (int)$token['token_id'],
            "empresa_id"    => (int)$token['empresa_id'],
            "empresa"       => $token['empresa'],
            "empleados"     => $empleados,
            "plan"          => $token['plan'],
            "usos_max"      => $usos_max,
            "usos_actuales" => $usos_actuales
        ];

        return $this->jsonResponse($response, $payload, [
            "status" => 200
        ]);
    }

    /**
     * GET /api/empresas/{id}/tokens
     * Lista los tokens vinculados a una empresa
     */
    public function listarPorEmpresa(Request $request, Response $response, array $args): Response {
        $empresaId = $args['id'];
        $db = Database::getConnection();

        // Consultamos los tokens y con LEFT JOIN la fase que actualmente está 'activa'
        $sql = "SELECT 
                    t.id,
                    t.codigo,
                    t.usos_max,
                    t.usos_actuales,
                    t.empresa_id,
                    f.id AS fase_id,
                    f.nombre AS fase_nombre,
                    f.tokens_asignados AS tokens_asignados_fase,
                    f.tokens_usados AS tokens_usados_fase,
                    f.estado AS estado_fase
                FROM tokens t
                LEFT JOIN fases_evaluacion f ON f.token_id = t.id AND f.estado = 'activa'
                WHERE t.empresa_id = :empresa_id";

        $stmt = $db->prepare($sql);
        $stmt->execute(['empresa_id' => $empresaId]);
        $tokens = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        $response->getBody()->write(json_encode(['data' => $tokens]));
        return $response->withHeader('Content-Type', 'application/json');
    }

    /**
     * POST /api/empresas/{id}/tokens
     * Crea un token inyectando usos_max
     */
    public function crear(Request $request, Response $response, array $args): Response {
        $empresa_id = $args['id']; 
        $fase_id = $data['fase_id'] ?? null; // 👈 Agregamos fase_id
        $tipo_guia = $data['tipo_guia'] ?? 'guia_II';
        
        $rawBody = file_get_contents('php://input');
        $data = json_decode($rawBody, true);

        $usos_max = isset($data['usos_max']) ? (int)$data['usos_max'] : 200;

        // Generación de código único
        $codigo = 'TOK-' . strtoupper(substr(md5(uniqid(rand(), true)), 0, 8));

        $db = Database::getConnection();
        $stmt = $db->prepare("
            INSERT INTO tokens (empresa_id, fase_id, codigo, tipo_guia, activo, created_at)
            VALUES (?, ?, ?, ?, 1, NOW())
        ");
        $stmt->execute([$empresa_id, $fase_id, $codigo, $tipo_guia]);

        return $this->jsonResponse($response, [
            "id" => (int)$db->lastInsertId(), 
            "codigo" => $codigo
        ], [
            "status" => 201,
            "meta" => [
                "ok" => true,
                "message" => "Token generado con éxito"
            ]
        ]);
    }

    /**
     * PUT /api/token/{codigo}/uso
     * Registra el uso incremental (+1) de un token tras completar la encuesta
     */
    public function incrementarUso(Request $request, Response $response, array $args): Response {
        $codigo = $args['codigo'] ?? '';

        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT * FROM tokens WHERE codigo = ? AND activo = 1");
        $stmt->execute([$codigo]);
        $token = $stmt->fetch();

        if (!$token) {
            return $this->jsonResponse($response, null, [
                "status" => 404,
                "meta" => ["message" => "Token no válido o inactivo"]
            ]);
        }

        if ((int)$token['usos_actuales'] >= (int)$token['usos_max']) {
            return $this->jsonResponse($response, null, [
                "status" => 400,
                "meta" => ["message" => "Límite de usos excedido"]
            ]);
        }

        // Mutación de usos usando el ID físico
        $update = $db->prepare("UPDATE tokens SET usos_actuales = usos_actuales + 1 WHERE id = ?");
        $update->execute([$token['id']]);

        return $this->jsonResponse($response, [
            "message" => "Uso registrado con éxito", 
            "usos_actuales" => (int)$token['usos_actuales'] + 1
        ], [
            "status" => 200
        ]);
    }

    public function eliminar(Request $request, Response $response, array $args): Response {
        $id = (int)$args['id'];
        $db = Database::getConnection();

        // 🔍 Verificar si el token existe y si ya tiene usos
        $stmt = $db->prepare("SELECT usos_actuales FROM tokens WHERE id = ?");
        $stmt->execute([$id]);
        $token = $stmt->fetch();

        if (!$token) {
            return $this->jsonResponse($response, null, [
                "status" => 404,
                "meta" => ["message" => "El token especificado no existe."]
            ]);
        }

        // 🛡️ Guardarraíl de integridad: Bloquear eliminación si ya fue usado
        if ((int)$token['usos_actuales'] > 0) {
            return $this->jsonResponse($response, null, [
                "status" => 400,
                "meta" => ["message" => "No es posible eliminar un token que ya registra usos en el sistema."]
            ]);
        }

        // Eliminación física o lógica (según prefieras, aquí física ya que no tiene usos)
        $delete = $db->prepare("DELETE FROM tokens WHERE id = ?");
        $delete->execute([$id]);

        return $this->jsonResponse($response, ["id" => $id], [
            "status" => 200,
            "meta" => [
                "ok" => true,
                "message" => "Token eliminado con éxito."
            ]
        ]);
    }
}