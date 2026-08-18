<?php
namespace App\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use App\Database;

class EmpresaController extends BaseController {
    public function listar(Request $request, Response $response): Response {
        $db = Database::getConnection();
        $sql = "SELECT 
                    id, 
                    nombre, 
                    rfc, 
                    empleados, 
                    plan, 
                    activo 
                FROM empresas 
                WHERE activo = 1";
                
        $empresas = $db->query($sql)->fetchAll();
        return $this->jsonResponse($response, $empresas);
    }

    public function crear(Request $request, Response $response): Response {
        $rawBody = file_get_contents('php://input');
        $data = json_decode($rawBody, true);

        $empresa = isset($data['empresa']) ? trim($data['empresa']) : '';
        $rfc = isset($data['rfc']) ? trim($data['rfc']) : '';
        $plan = isset($data['plan']) ? $data['plan'] : 'basico';
        $empleados = isset($data['empleados']) ? (int)$data['empleados'] : 0;

        // Caso de error: Faltan campos obligatorios (HTTP 400)
        if (empty($empresa) || empty($rfc)) {
            return $this->jsonResponse($response, null, [
                "status" => 400,
                "meta" => ["message" => "Empresa y RFC son obligatorios"]
            ]);
        }

        $db = Database::getConnection();
        $stmt = $db->prepare("INSERT INTO empresas (empresa, rfc, plan, empleados) VALUES (?, ?, ?, ?)");
        $stmt->execute([$empresa, $rfc, $plan, $empleados]);

        // Caso de éxito: Registro creado (HTTP 201)
        return $this->jsonResponse($response, ["id" => (int)$db->lastInsertId()], [
            "status" => 201,
            "meta" => [
                "ok" => true,
                "message" => "Empresa creada con éxito"
            ]
        ]);
    }

    public function detalle(Request $request, Response $response, array $args): Response {
        $id = $args['id'];
        $db = Database::getConnection();

        $stmt = $db->prepare("SELECT * FROM empresas WHERE id = ?");
        $stmt->execute([$id]);
        $empresa = $stmt->fetch();

        if (!$empresa) {
            return $this->jsonResponse($response, ["message" => "Empresa no encontrada"], [
                "status" => 404
            ]);
        }

        // Obtener plantas asociadas
        $stmtPlanta = $db->prepare("SELECT id, nombre FROM plantas WHERE empresa_id = ? and activo = 1");
        $stmtPlanta->execute([$id]);
        $empresa['plantas'] = $stmtPlanta->fetchAll();

        // Obtener departamentos asociados
        $stmtDepto = $db->prepare("SELECT id, nombre FROM departamentos WHERE empresa_id = ? AND activo = 1");
        $stmtDepto->execute([$id]);
        $departamentos = $stmtDepto->fetchAll();

        // Obtener TODOS los puestos vigentes de la empresa
        $stmtPuestos = $db->prepare("SELECT id, nombre, departamento_id FROM puestos WHERE empresa_id = ? AND activo = 1");
        $stmtPuestos->execute([$id]);
        $puestosAll = $stmtPuestos->fetchAll();

        // Anidar cada puesto dentro de su departamento correspondiente
        foreach ($departamentos as &$depto) {
            $depto['puestos'] = array_values(array_filter($puestosAll, function($puesto) use ($depto) {
                return (int)$puesto['departamento_id'] === (int)$depto['id'];
            }));
        }

        // Inyectamos el arreglo de departamentos ya estructurado
        $empresa['departamentos'] = $departamentos;
        $empresa['puestos'] = $puestosAll;

        return $this->jsonResponse($response, $empresa);
    }

    public function editar(Request $request, Response $response, array $args): Response {
        $id = $args['id'];
        
        $rawBody = file_get_contents('php://input');
        $data = json_decode($rawBody, true);

        $nombre = isset($data['nombre']) ? trim($data['nombre']) : '';
        $rfc = isset($data['rfc']) ? trim($data['rfc']) : '';
        $plan = isset($data['plan']) ? trim($data['plan']) : 'Básico';
        $empleados = isset($data['empleados']) ? (int)$data['empleados'] : 0;

        if (empty($nombre) || empty($rfc)) {
            return $this->jsonResponse($response, null, [
                "status" => 400,
                "meta" => ["message" => "El nombre de la empresa y el RFC son obligatorios para actualizar"]
            ]);
        }

        $db = Database::getConnection();
        
        // Actualizar ocupando la columna 'nombre' y refrescando 'updated_at'
        $stmt = $db->prepare("UPDATE empresas SET nombre = ?, rfc = ?, plan = ?, empleados = ?, updated_at = NOW() WHERE id = ?");
        $stmt->execute([$nombre, $rfc, $plan, $empleados, $id]);

        // Éxito: HTTP 200 ocupando el array de opciones unificado
        return $this->jsonResponse($response, ["id" => (int)$id], [
            "status" => 200,
            "meta" => [
                "ok" => true,
                "message" => "Empresa actualizada correctamente"
            ]
        ]);
    }

    public function desactivar(Request $request, Response $response, array $args): Response {
        $id = $args['id'];
        $db = Database::getConnection();
        $stmt = $db->prepare("UPDATE empresas SET activo = 0 WHERE id = ?");
        $stmt->execute([$id]);

        return $this->jsonResponse($response, ["message" => "Empresa desactivada correctamente"], [
            "status" => 200
        ]);
    }
}