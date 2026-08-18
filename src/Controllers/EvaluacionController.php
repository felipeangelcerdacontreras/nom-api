<?php
namespace App\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use App\Services\EvaluacionService;
use App\Database;

class EvaluacionController extends BaseController {

    public function guardar(Request $request, Response $response): Response {
        // Soporte tolerante para la lectura del Body (Parsed o Raw Stream)
        $data = $request->getParsedBody();
        if (empty($data)) {
            $rawBody = file_get_contents('php://input');
            $data = json_decode($rawBody, true);
        }

        $token_id          = $data['token_id'] ?? null;
        $empresa_id        = $data['empresa_id'] ?? null;
        $planta_id         = $data['planta_id'] ?? null;
        $departamento_id   = $data['departamento_id'] ?? null;
        $puesto_id         = $data['puesto_id'] ?? null;
        $tipo_cuestionario = $data['tipo_cuestionario'] ?? 'grande'; 
        $respuestas        = $data['respuestas'] ?? [];
        $fase_id = $data['fase_id'] ?? null;
        $tipo_guia = $data['tipo_guia'] ?? 'guia_II';
        $requiere_atencion_clinica = $data['requiere_atencion_clinica'] ?? 0;
        $score_categoria = isset($data['score_categoria']) ? json_encode($data['score_categoria']) : null;


        // Captura segura del colaborador
        $nombre_colaborador = 'Anónimo';
        if (isset($data['nombre_colaborador'])) {
            if (is_array($data['nombre_colaborador']) && isset($data['nombre_colaborador']['nombre'])) {
                $nombre_colaborador = trim($data['nombre_colaborador']['nombre']);
            } else if (is_string($data['nombre_colaborador'])) {
                $nombre_colaborador = trim($data['nombre_colaborador']);
            }
        }
        
        $nombre_formateado = mb_convert_case(trim($nombre_colaborador), MB_CASE_TITLE, "UTF-8");

        // Validación de campos obligatorios según el contrato de la API
        if (!$empresa_id || empty($respuestas)) {
            return $this->jsonResponse($response, null, [
                'status' => 400,
                'meta' => [
                    'ok' => false,
                    'message' => 'Datos de evaluación incompletos o sin respuestas'
                ]
            ]);
        }

        // ═══════════════════════════════════════════════════════════════════════
        // 🧠 PROCESAMIENTO Y CALIFICACIÓN NOM-035
        // ═══════════════════════════════════════════════════════════════════════
        $scores = [
            "Ambiente de trabajo"           => 0,
            "Carga de trabajo"              => 0,
            "Control del trabajo"           => 0,
            "Jornada de trabajo"            => 0,
            "Interferencia trabajo-familia" => 0,
            "Liderazgo"                     => 0,
            "Relaciones en el trabajo"      => 0,
            "Violencia"                     => 0
        ];

        $score_total = 0;

        // Agrupación y suma de puntajes por Dominios normativos
        foreach ($respuestas as $resp) {
            $dominio = $resp['dominio'] ?? null;
            $valor   = (int)($resp['valor'] ?? 0);
            
            if (array_key_exists($dominio, $scores)) {
                $scores[$dominio] += $valor;
            }
            $score_total += $valor;
        }

        // Determinación del Nivel de Riesgo según la STPS (Guías II y III)
        $nivel_general = 'Bajo';
        if ($tipo_cuestionario === 'grande') {
            if ($score_total >= 50 && $score_total < 75)  $nivel_general = 'Medio';
            if ($score_total >= 75)                        $nivel_general = 'Alto';
        } else { 
            if ($score_total >= 20 && $score_total < 35)  $nivel_general = 'Medio';
            if ($score_total >= 35)                        $nivel_general = 'Alto';
        }

        // Generación del Folio único institucional
        $folio = 'FOL-' . strtoupper(uniqid());

        // ═══════════════════════════════════════════════════════════════════════
        // 💾 INSERCIÓN COMPATIBLE CON LAS COLUMNAS DE TU TABLA
        // ═══════════════════════════════════════════════════════════════════════
        $db = Database::getConnection();
        
        $sql = "INSERT INTO evaluaciones (
            folio, token_id, empresa_id, fase_id, planta_id, departamento_id, puesto_id, 
            nombre_colaborador, tipo_cuestionario, tipo_guia, requiere_atencion_clinica,
            score_ambiente, score_carga, score_control, score_jornada, 
            score_interferencia, score_liderazgo, score_relaciones, score_violencia, 
            score_categoria, score_total, nivel_general, completada, created_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, NOW())";
                
        $stmt = $db->prepare($sql);
        
        $stmt->execute([
            $folio,
            $token_id,
            $empresa_id,
            $planta_id,
            $departamento_id,
            $puesto_id,
            $nombre_formateado,
            $tipo_cuestionario,
            $scores["Ambiente de trabajo"],
            $scores["Carga de trabajo"],
            $scores["Control del trabajo"],
            $scores["Jornada de trabajo"],
            $scores["Interferencia trabajo-familia"],
            $scores["Liderazgo"],
            $scores["Relaciones en el trabajo"],
            $scores["Violencia"],
            $score_total,
            $nivel_general
        ]);

        // 2. Contar de manera real cuántas evaluaciones completadas tiene este token_id
        $sqlCount = "SELECT COUNT(*) as total_usos FROM evaluaciones WHERE token_id = ? AND completada = 1";
        $stmtCount = $db->prepare($sqlCount);
        $stmtCount->execute([$token_id]);
        $resultadoUsos = $stmtCount->fetch(\PDO::FETCH_ASSOC);
        
        $usosReales = isset($resultadoUsos['total_usos']) ? (int)$resultadoUsos['total_usos'] : 1;

        // 3. Forzar al token a tener EXACTAMENTE el conteo real de la base de datos
        $sqlUpdate = "UPDATE tokens SET 
                        usos_actuales = ?,
                        updated_at = NOW()   
                      WHERE id = ?";
                    
        $stmtUpdate = $db->prepare($sqlUpdate);
        $stmtUpdate->execute([
            $usosReales,
            $token_id
        ]);
        // ═══════════════════════════════════════════════════════════════════════
        // 📦 RESPUESTA FORMATO ESTÁNDAR (UNIFICADO)
        // ═══════════════════════════════════════════════════════════════════════
        return $this->jsonResponse(
            $response, 
            [
                'folio'         => $folio,
                'nivel_general' => $nivel_general,
                'scores'        => $scores
            ], 
            [
                'status' => 201,
                'meta' => [
                    'ok'      => true,
                    'message' => 'Evaluación calificada y guardada según NOM-035'
                ]
            ]
        );
    }

    public function listar(Request $request, Response $response): Response {
        $queryParams = $request->getQueryParams();
        
        // Parámetros opcionales para filtrar
        $empresa_id = $queryParams['empresa_id'] ?? null;
        $planta_id = $queryParams['planta_id'] ?? null;
        $departamento_id = $queryParams['departamento_id'] ?? null;
        $puesto_id = $queryParams['puesto_id'] ?? null;
        $nivel = $queryParams['nivel_general'] ?? null;

        $sql = "SELECT 
                e.id, 
                e.folio, 
                e.empresa_id, 
                e.planta_id, 
                e.departamento_id, 
                e.puesto_id, 
                e.nombre_colaborador, -- ¡Faltaba esta!
                e.score_total, 
                e.nivel_general, 
                e.created_at,
                d.nombre AS departamento, -- Traemos el nombre del depto
                p.nombre AS puesto         -- Traemos el nombre del puesto
            FROM evaluaciones e
            LEFT JOIN departamentos d ON e.departamento_id = d.id
            LEFT JOIN puestos p ON e.puesto_id = p.id
            WHERE 1=1";
        $params = [];

        if ($empresa_id) { $sql .= " AND e.empresa_id = ?"; $params[] = $empresa_id; }
        if ($planta_id) { $sql .= " AND e.planta_id = ?"; $params[] = $planta_id; }
        if ($departamento_id) { $sql .= " AND e.departamento_id = ?"; $params[] = $departamento_id; }
        if ($puesto_id) { $sql .= " AND e.puesto_id = ?"; $params[] = $puesto_id; }
        if ($nivel) { $sql .= " AND e.nivel_general = ?"; $params[] = $nivel; }

        $db = Database::getConnection();
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $evaluaciones = $stmt->fetchAll();

        // 🔥 CORRECCIÓN CRÍTICA: Envolvemos el resultado en la estructura {"data": [...]}
        return $this->jsonResponse($response, [
            "data" => $evaluaciones,
            "total" => count($evaluaciones),
            "page" => 1,
            "per_page" => count($evaluaciones),
            "last_page" => 1
        ]);
    }

    public function detalle(Request $request, Response $response, array $args): Response {
    $param = $args['folio']; // Puede ser tanto el folio (string) como el ID (numérico)
    $db = Database::getConnection(); //

    // 1. Traemos la evaluación con los datos de relaciones (JOINs)
    $stmt = $db->prepare("
        SELECT 
            e.*,
            d.nombre AS departamento,
            p.nombre AS puesto,
            pl.nombre AS planta,
            emp.nombre AS empresa
        FROM evaluaciones e
        LEFT JOIN departamentos d ON e.departamento_id = d.id
        LEFT JOIN puestos p ON e.puesto_id = p.id
        LEFT JOIN plantas pl ON e.planta_id = pl.id
        LEFT JOIN empresas emp ON e.empresa_id = emp.id
        WHERE e.folio = ? OR e.id = ?
    "); //
    $stmt->execute([$param, $param]); //
    $eval = $stmt->fetch(); //

    if (!$eval) { //
        return $this->jsonResponse($response, null, [
            'status' => 404,
            'meta' => [
                'ok' => false,
                'message' => 'Evaluación no encontrada'
            ]
        ]); //
    }

    // 2. Mapeamos los subtotales guardados en la BD a la estructura 'scores'
    $eval['scores'] = [
        "Ambiente de trabajo"           => (int)($eval['score_ambiente'] ?? 0),
        "Carga de trabajo"              => (int)($eval['score_carga'] ?? 0),
            "Control del trabajo"           => (int)($eval['score_control'] ?? 0),
            "Jornada de trabajo"            => (int)($eval['score_jornada'] ?? 0),
            "Interferencia trabajo-familia" => (int)($eval['score_interferencia'] ?? 0),
            "Liderazgo"                     => (int)($eval['score_liderazgo'] ?? 0),
            "Relaciones en el trabajo"      => (int)($eval['score_relaciones'] ?? 0),
            "Violencia"                     => (int)($eval['score_violencia'] ?? 0),
        ];

        // 3. Generamos el Dictamen de Actuación y Sugerencia Oficial (Tabla A.1 STPS)
        $eval['dictamen_sugerido'] = \App\Services\EvaluacionService::obtenerDictamenSugerido(
            $eval['tipo_cuestionario'] ?? 'grande',
            $eval['nivel_general'] ?? 'Nulo'
        );

        // 4. Retornamos la estructura enriquecida
        return $this->jsonResponse($response, ['data' => $eval]); //
    }
}