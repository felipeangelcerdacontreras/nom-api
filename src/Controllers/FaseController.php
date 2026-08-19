<?php

namespace App\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use App\Database;
use PDO;

class FaseController extends BaseController {

    /**
     * 1. Crear Fase Inicial o Asignar Fase 1 a un Token que se creó SIN fases
     */
    public function crearFase(Request $request, Response $response): Response {
        $data = $request->getParsedBody();
        $empresa_id = $data['empresa_id'] ?? null;
        $nombre = $data['nombre'] ?? 'Fase 1 - Diagnóstico Inicial';
        $tokens_asignados = (int)($data['tokens_asignados'] ?? 0);
        $usos_max_bolsa = (int)($data['usos_max'] ?? 200);

        if (!$empresa_id) {
            return $this->jsonResponse($response, ["message" => "El ID de la empresa es obligatorio"], ["status" => 400]);
        }

        $db = Database::getConnection();
        $db->beginTransaction();

        try {
            // A) Buscar si existe un token activo para la empresa
            $stmtTokenExist = $db->prepare("SELECT * FROM tokens WHERE empresa_id = ? AND activo = 1 LIMIT 1 FOR UPDATE");
            $stmtTokenExist->execute([$empresa_id]);
            $tokenExistente = $stmtTokenExist->fetch(PDO::FETCH_ASSOC);

            if ($tokenExistente) {
                $tokenId = $tokenExistente['id'];
                $usosActualmenteRealizados = (int)$tokenExistente['usos_actuales'];

                // VALIDACIÓN CLAVE: Si ya hay aplicaciones hechas (ej. 25), 
                // la fase no puede crearse con menos de esas aplicaciones.
                if ($tokens_asignados < $usosActualmenteRealizados) {
                    $db->rollBack();
                    return $this->jsonResponse($response, [
                        "message" => "No puedes asignar menos tokens ({$tokens_asignados}) que los que ya se han respondido ({$usosActualmenteRealizados})."
                    ], ["status" => 400]);
                }
            } else {
                // Si no existe token, creamos el token global
                $codigo = 'TOK-' . strtoupper(substr(md5(uniqid(mt_rand(), true)), 0, 8));
                $stmtToken = $db->prepare("
                    INSERT INTO tokens (empresa_id, codigo, tipo_guia, usos_max, usos_actuales, activo, created_at)
                    VALUES (?, ?, 'guia_II', ?, 0, 1, NOW())
                ");
                $stmtToken->execute([$empresa_id, $codigo, $usos_max_bolsa]);
                $tokenId = $db->lastInsertId();
                $usosActualmenteRealizados = 0;
            }

            // B) Registrar la Fase 1
            $stmtFase = $db->prepare("
                INSERT INTO fases_evaluacion (empresa_id, token_id, nombre, tokens_asignados, tokens_usados, estado, created_at)
                VALUES (?, ?, ?, ?, ?, 'activa', NOW())
            ");
            $stmtFase->execute([$empresa_id, $tokenId, $nombre, $tokens_asignados, $usosActualmenteRealizados]);
            $fase_id = $db->lastInsertId();

            $db->commit();

            return $this->jsonResponse($response, [
                "message" => "Fase asignada correctamente",
                "fase_id" => $fase_id,
                "token_id" => $tokenId,
                "tokens_asignados" => $tokens_asignados,
                "tokens_usados" => $usosActualmenteRealizados
            ], ["status" => 201]);

        } catch (\Exception $e) {
            $db->rollBack();
            return $this->jsonResponse($response, ["message" => "Error al procesar la fase: " . $e->getMessage()], ["status" => 500]);
        }
    }

    /**
     * 2. Realizar Corte y Abrir "Siguiente Fase"
     */
    public function realizarCorteFase(Request $request, Response $response): Response {
        $data = $request->getParsedBody();
        $tokenId = $data['token_id'] ?? null;
        $nombreSiguienteFase = $data['nombre_siguiente_fase'] ?? 'Siguiente Fase';
        $tokensAsignadosSiguiente = (int)($data['tokens_asignados'] ?? 0);

        if (!$tokenId || $tokensAsignadosSiguiente <= 0) {
            return $this->jsonResponse($response, ["message" => "Datos de corte inválidos"], ["status" => 400]);
        }

        $db = Database::getConnection();
        $db->beginTransaction();

        try {
            $stmtToken = $db->prepare("SELECT * FROM tokens WHERE id = ? FOR UPDATE");
            $stmtToken->execute([$tokenId]);
            $token = $stmtToken->fetch(PDO::FETCH_ASSOC);

            if (!$token) {
                throw new \Exception("El token no existe.");
            }

            // 1. Cerrar la fase activa previa
            $stmtCerrar = $db->prepare("UPDATE fases_evaluacion SET estado = 'cerrada' WHERE token_id = ? AND estado = 'activa'");
            $stmtCerrar->execute([$tokenId]);

            // 2. Insertar la nueva fase
            $stmtNueva = $db->prepare("
                INSERT INTO fases_evaluacion (empresa_id, token_id, nombre, tokens_asignados, tokens_usados, estado, created_at)
                VALUES (?, ?, ?, ?, 0, 'activa', NOW())
            ");
            $stmtNueva->execute([$token['empresa_id'], $tokenId, $nombreSiguienteFase, $tokensAsignadosSiguiente]);
            $nuevaFaseId = $db->lastInsertId();

            $db->commit();
            return $this->jsonResponse($response, ['message' => 'Corte de fase realizado con éxito'], ["status" => 200]);

        } catch (\Exception $e) {
            $db->rollBack();
            return $this->jsonResponse($response, ['message' => $e->getMessage()], ["status" => 500]);
        }
    }
}