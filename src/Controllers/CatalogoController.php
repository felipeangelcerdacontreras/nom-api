<?php
namespace App\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use App\Database;

class CatalogoController extends BaseController {
    
    // === Plantas ===
    public function listarPlantas(Request $request, Response $response, array $args): Response {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT * FROM plantas WHERE empresa_id = ? AND activo = 1");
        $stmt->execute([$args['id']]);
        
        // El BaseController lo envuelve automáticamente en {"data": [...]}
        return $this->jsonResponse($response, $stmt->fetchAll(), [
            "status" => 200
        ]);
    }

    public function crearPlanta(Request $request, Response $response, array $args): Response {
        $data = $request->getParsedBody();
        if (empty($data)) {
            $rawBody = file_get_contents('php://input');
            $data = json_decode($rawBody, true);
        }

        $nombre = isset($data['nombre']) ? trim($data['nombre']) : '';

        if (empty($nombre)) {
            return $this->jsonResponse($response, null, [
                "status" => 400,
                "meta" => ["message" => "El nombre de la planta es requerido"]
            ]);
        }

        $db = Database::getConnection();
        $stmt = $db->prepare("INSERT INTO plantas (empresa_id, nombre, activo, created_at, updated_at) VALUES (?, ?, 1, NOW(), NOW())");
        $stmt->execute([$args['id'], $nombre]);

        return $this->jsonResponse($response, ["id" => (int)$db->lastInsertId()], [
            "status" => 201,
            "meta" => [
                "ok" => true,
                "message" => "Planta creada con éxito"
            ]
        ]);
    }
    public function eliminarPlanta(Request $request, Response $response, array $args): Response {
        $id = (int)$args['id'];
        $db = Database::getConnection();
        
        $stmt = $db->prepare("UPDATE plantas SET activo = 0 WHERE id = ?");
        $stmt->execute([$id]);

        return $this->jsonResponse($response, ["id" => $id], [
            "status" => 200,
            "meta" => ["ok" => true, "message" => "Planta eliminada correctamente"]
        ]);
    }

    // === Departamentos ===
    public function listarDepartamentos(Request $request, Response $response, array $args): Response {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT * FROM departamentos WHERE empresa_id = ? AND activo = 1");
        $stmt->execute([$args['id']]);
        
        return $this->jsonResponse($response, $stmt->fetchAll(), [
            "status" => 200
        ]);
    }

    public function crearDepartamento(Request $request, Response $response, array $args): Response {
        $data = $request->getParsedBody();
        if (empty($data)) {
            $rawBody = file_get_contents('php://input');
            $data = json_decode($rawBody, true);
        }

        $nombre = isset($data['nombre']) ? trim($data['nombre']) : '';

        if (empty($nombre)) {
            return $this->jsonResponse($response, null, [
                "status" => 400,
                "meta" => ["message" => "El nombre del departamento es requerido"]
            ]);
        }

        $db = Database::getConnection();
        $stmt = $db->prepare("INSERT INTO departamentos (empresa_id, nombre, activo, created_at, updated_at) VALUES (?, ?, 1, NOW(), NOW())");
        $stmt->execute([$args['id'], $nombre]);

        return $this->jsonResponse($response, ["id" => (int)$db->lastInsertId()], [
            "status" => 201,
            "meta" => [
                "ok" => true,
                "message" => "Departamento creado con éxito"
            ]
        ]);
    }
    public function eliminarDepartamento(Request $request, Response $response, array $args): Response {
        $id = (int)$args['id'];
        $db = Database::getConnection();
        
        // Desactivamos el departamento
        $stmt = $db->prepare("UPDATE departamentos SET activo = 0 WHERE id = ?");
        $stmt->execute([$id]);

        // Opcional: Desactivar en cascada los puestos asociados a este departamento
        $stmtPuestos = $db->prepare("UPDATE puestos SET activo = 0 WHERE departamento_id = ?");
        $stmtPuestos->execute([$id]);

        return $this->jsonResponse($response, ["id" => $id], [
            "status" => 200,
            "meta" => ["ok" => true, "message" => "Departamento y puestos asociados eliminados correctamente"]
        ]);
    }

    // === Puestos ===
    public function listarPuestos(Request $request, Response $response, array $args): Response {
        $db = Database::getConnection();
        // Nota: en la ruta pasas /departamentos/{id}/puestos, por lo que $args['id'] es el departamento_id
        $stmt = $db->prepare("SELECT * FROM puestos WHERE departamento_id = ? AND activo = 1");
        $stmt->execute([$args['id']]);
        
        return $this->jsonResponse($response, $stmt->fetchAll(), [
            "status" => 200
        ]);
    }
    public function crearPuesto(Request $request, Response $response, array $args): Response {
        $data = $request->getParsedBody();
        if (empty($data)) {
            $rawBody = file_get_contents('php://input');
            $data = json_decode($rawBody, true);
        }

        $nombre = isset($data['nombre']) ? trim($data['nombre']) : '';
        $departamento_id = (int)$args['id'];

        if (empty($nombre)) {
            return $this->jsonResponse($response, null, [
                "status" => 400,
                "meta" => ["message" => "El nombre del puesto es requerido"]
            ]);
        }

        $db = Database::getConnection();

        // 🔍 Buscamos la empresa_id correspondiente al departamento para no romper la FK
        $stmtDepto = $db->prepare("SELECT empresa_id FROM departamentos WHERE id = ? LIMIT 1");
        $stmtDepto->execute([$departamento_id]);
        $depto = $stmtDepto->fetch();

        if (!$depto) {
            return $this->jsonResponse($response, null, [
                "status" => 404,
                "meta" => ["message" => "El departamento especificado no existe."]
            ]);
        }

        $empresa_id = (int)$depto['empresa_id'];

        // 💥 CORRECCIÓN: Insertamos tanto departamento_id como empresa_id
        $stmt = $db->prepare("INSERT INTO puestos (departamento_id, empresa_id, nombre, activo, created_at ) VALUES (?, ?, ?, 1, NOW())");
        $stmt->execute([$departamento_id, $empresa_id, $nombre]);

        return $this->jsonResponse($response, ["id" => (int)$db->lastInsertId()], [
            "status" => 201,
            "meta" => [
                "ok" => true,
                "message" => "Puesto creado con éxito"
            ]
        ]);
    }
    public function eliminarPuesto(Request $request, Response $response, array $args): Response {
        $id = (int)$args['id'];
        $db = Database::getConnection();
        
        $stmt = $db->prepare("UPDATE puestos SET activo = 0 WHERE id = ?");
        $stmt->execute([$id]);

        return $this->jsonResponse($response, ["id" => $id], [
            "status" => 200,
            "meta" => ["ok" => true, "message" => "Puesto eliminado correctamente"]
        ]);
    }
}