<?php

namespace App\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use App\Database;
use PDO;

class FaseController extends BaseController {

    /**
     * 1. Crear Fase Inicial o Siguiente Fase
     */
    public function crearFase(Request $request, Response $response): Response {
        $data = $request->getParsedBody();
        $empresa_id = $data['empresa_id'] ?? null;
        $nombre = $data['nombre'] ?? 'Fase de Evaluación';
        $tokens_asignados = (int)($data['tokens_asignados'] ?? 0);
        $usos_max_bolsa = (int)($data['usos_max'] ?? 200); // Bolsa global de tokens (ej. 200)

        if (!$empresa_id || $tokens_asignados <= 0) {
            return $this->jsonResponse($response, ["message" => "Datos de la fase inválidos"], ["status" => 400]);
        }

        $db = Database::getConnection();
        $db->beginTransaction();

        try {
            // A) Registrar la nueva Fase de Evaluación
            $stmtFase = $db->prepare("
                INSERT INTO fases_evaluacion (empresa_id, nombre, tokens_asignados, tokens_usados, estado, created_at)
                VALUES (?, ?, ?, 0, 'activa', NOW())
            ");
            $stmtFase->execute([$empresa_id, $nombre, $tokens_asignados]);
            $fase_id = $db->lastInsertId();

            // B) Buscar si ya existe un Token global para la empresa o crear uno nuevo con la bolsa total (200)
            $stmtTokenExist = $db->prepare("SELECT id FROM tokens WHERE empresa_id = ? AND activo = 1 LIMIT 1");
            $stmtTokenExist->execute([$empresa_id]);
            $tokenExistente = $stmtTokenExist->fetch(PDO::FETCH_ASSOC);

            if ($tokenExistente) {
                // Actualizar el token existente para que apunte a la nueva fase activa
                $stmtUpdate = $db->prepare("UPDATE tokens SET fase_id = ? WHERE id = ?");
                $stmtUpdate->execute([$fase_id, $tokenExistente['id']]);
                $tokenId = $tokenExistente['id'];
            } else {
                // Crear token global con la bolsa total completa (200) y asignarle la Fase 1
                $codigo = 'TOK-' . strtoupper(substr(md5(uniqid(mt_rand(), true)), 0, 8));
                $stmtToken = $db->prepare("
                    INSERT INTO tokens (empresa_id, fase_id, codigo, tipo_guia, usos_max, usos_actuales, activo, created_at)
                    VALUES (?, ?, ?, 'guia_II', ?, 0, 1, NOW())
                ");
                $stmtToken->execute([$empresa_id, $fase_id, $codigo, $usos_max_bolsa]);
                $tokenId = $db->lastInsertId();
            }

            $db->commit();

            return $this->jsonResponse($response, [
                "message" => "Fase registrada correctamente",
                "fase_id" => $fase_id,
                "token_id" => $tokenId,
                "tokens_asignados" => $tokens_asignados
            ], ["status" => 201]);

        } catch (\Exception $e) {
            $db->rollBack();
            return $this->jsonResponse($response, ["message" => "Error al crear la fase: " . $e->getMessage()], ["status" => 500]);
        }
    }

    /**
     * 2. Realizar Corte y Abrir "Siguiente Fase"
     */
    public function realizarCorteYSiguienteFase(Request $request, Response $response): Response {
        $data = $request->getParsedBody();
        $token_id = $data['token_id'] ?? null;
        $nombre_siguiente_fase = $data['nombre_siguiente_fase'] ?? 'Siguiente Fase de Reevaluación';
        $tokens_siguiente_fase = (int)($data['tokens_asignados'] ?? 0);

        if (!$token_id || $tokens_siguiente_fase <= 0) {
            return $this->jsonResponse($response, ["message" => "Proporcione la cantidad de tokens para la siguiente fase"], ["status" => 400]);
        }

        $db = Database::getConnection();
        $db->beginTransaction();

        try {
            // A) Obtener el token y la fase actual vinculada
            $stmt = $db->prepare("SELECT t.*, f.id as fase_actual_id, f.tokens_asignados, f.tokens_usados FROM tokens t LEFT JOIN fases_evaluacion f ON t.fase_id = f.id WHERE t.id = ? FOR UPDATE");
            $stmt->execute([$token_id]);
            $tokenData = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$tokenData) {
                $db->rollBack();
                return $this->jsonResponse($response, ["message" => "Token no encontrado"], ["status" => 404]);
            }

            // B) Cerrar la fase actual
            if ($tokenData['fase_actual_id']) {
                $stmtCerrar = $db->prepare("UPDATE fases_evaluacion SET estado = 'cerrada', updated_at = NOW() WHERE id = ?");
                $stmtCerrar->execute([$tokenData['fase_actual_id']]);
            }

            // C) Crear la nueva Fase (Siguiente Fase)
            $stmtNuevaFase = $db->prepare("
                INSERT INTO fases_evaluacion (empresa_id, nombre, tokens_asignados, tokens_usados, estado, created_at)
                VALUES (?, ?, ?, 0, 'activa', NOW())
            ");
            $stmtNuevaFase->execute([$tokenData['empresa_id'], $nombre_siguiente_fase, $tokens_siguiente_fase]);
            $nuevaFaseId = $db->lastInsertId();

            // D) Apuntar el mismo Token a la nueva Fase (manteniendo los usos_max en 200)
            $stmtUpdateToken = $db->prepare("UPDATE tokens SET fase_id = ? WHERE id = ?");
            $stmtUpdateToken->execute([$nuevaFaseId, $token_id]);

            $db->commit();

            return $this->jsonResponse($response, [
                "message" => "Corte realizado con éxito y nueva fase activada",
                "fase_anterior_id" => $tokenData['fase_actual_id'],
                "nueva_fase_id" => $nuevaFaseId,
                "tokens_asignados_nueva_fase" => $tokens_siguiente_fase
            ], ["status" => 200]);

        } catch (\Exception $e) {
            $db->rollBack();
            return $this->jsonResponse($response, ["message" => "Error al realizar el corte: " . $e->getMessage()], ["status" => 500]);
        }
    }
}