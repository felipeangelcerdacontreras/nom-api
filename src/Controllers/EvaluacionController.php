<?php
namespace App\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use App\Services\EvaluacionService;
use App\Database;

class EvaluacionController extends BaseController {

    public function guardar(Request $request, Response $response): Response {
        $data = $request->getParsedBody();
        if (empty($data)) {
            $rawBody = file_get_contents('php://input');
            $data = json_decode($rawBody, true);
        }

        // 1. Mapeo del Payload
        $token_id          = $data['token_id'] ?? null;
        $empresa_id        = $data['empresa_id'] ?? null;
        $planta_id         = $data['planta_id'] ?? null;
        $departamento_id   = $data['departamento_id'] ?? null;
        $puesto_id         = $data['puesto_id'] ?? null;
        $tipo_cuestionario = $data['tipo_cuestionario'] ?? 'pequena'; 
        $respuestas_raw = $data['respuestas'] ?? [];

        // Validamos si viene anidado (con la llave 'tipo_guia' y 'respuestas' adentro)
        if (isset($respuestas_raw['respuestas']) && is_array($respuestas_raw['respuestas'])) {
            $respuestas = $respuestas_raw['respuestas'];
        } else {
            $respuestas = $respuestas_raw;
        }

        // Manejo de nombre_colaborador
        $nombre_raw = 'Anónimo';
        if (isset($data['nombre_colaborador'])) {
            if (is_array($data['nombre_colaborador']) && isset($data['nombre_colaborador']['nombre'])) {
                $nombre_raw = $data['nombre_colaborador']['nombre'];
            } else if (is_string($data['nombre_colaborador'])) {
                $nombre_raw = $data['nombre_colaborador'];
            }
        }
        $nombre_colaborador = mb_convert_case(trim($nombre_raw), MB_CASE_TITLE, "UTF-8");

        if (!$empresa_id || empty($respuestas)) {
            return $this->jsonResponse($response, null, [
                'status' => 400,
                'meta' => ['ok' => false, 'message' => 'Datos de evaluación incompletos o sin respuestas']
            ]);
        }

        // 2. Acumuladores de Dominios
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

        // 3. Sumatoria directa (El front ya envía los puntos de riesgo reales calculados 0-4)
        foreach ($respuestas as $resp) {
            $dominio = $resp['dominio'] ?? null;
            $valor   = (int)($resp['valor'] ?? 0); 

            if (array_key_exists($dominio, $scores)) {
                $scores[$dominio] += $valor;
            }
            $score_total += $valor;
        }

        // 4. Baremos Oficiales STPS (5 Niveles)
        $nivel_general = 'Nulo';
        if ($tipo_cuestionario === 'pequena') { // Guía II (46 Preguntas)
            if ($score_total < 20)      $nivel_general = 'Nulo';
            elseif ($score_total < 45) $nivel_general = 'Bajo';
            elseif ($score_total < 70) $nivel_general = 'Medio';
            elseif ($score_total < 90) $nivel_general = 'Alto';
            else                       $nivel_general = 'Muy Alto';
        } else { // Guía III (72 Preguntas)
            if ($score_total < 50)      $nivel_general = 'Nulo';
            elseif ($score_total < 75) $nivel_general = 'Bajo';
            elseif ($score_total < 99) $nivel_general = 'Medio';
            elseif ($score_total < 140)$nivel_general = 'Alto';
            else                       $nivel_general = 'Muy Alto';
        }

        $folio = 'FOL-' . strtoupper(uniqid());
        $db = Database::getConnection();
        
        // 5. Inserción a la Base de Datos
        $sql = "INSERT INTO evaluaciones (
            folio, token_id, empresa_id, planta_id, departamento_id, puesto_id, 
            nombre_colaborador, tipo_cuestionario, 
            score_ambiente, score_carga, score_control, score_jornada, 
            score_interferencia, score_liderazgo, score_relaciones, score_violencia, 
            score_total, nivel_general, completada, created_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, NOW())";
                
        $stmt = $db->prepare($sql);
        $stmt->execute([
            $folio, $token_id, $empresa_id, $planta_id, $departamento_id, $puesto_id, 
            $nombre_colaborador, $tipo_cuestionario, 
            $scores["Ambiente de trabajo"], $scores["Carga de trabajo"], $scores["Control del trabajo"], 
            $scores["Jornada de trabajo"], $scores["Interferencia trabajo-familia"], $scores["Liderazgo"], 
            $scores["Relaciones en el trabajo"], $scores["Violencia"], 
            $score_total, $nivel_general
        ]);

        // 6. Actualizar usos del Token
        if ($token_id) {
            $stmtCount = $db->prepare("SELECT COUNT(*) as total_usos FROM evaluaciones WHERE token_id = ? AND completada = 1");
            $stmtCount->execute([$token_id]);
            $resUsos = $stmtCount->fetch(\PDO::FETCH_ASSOC);
            $usosReales = (int)($resUsos['total_usos'] ?? 1);

            $stmtUpdate = $db->prepare("UPDATE tokens SET usos_actuales = ?, updated_at = NOW() WHERE id = ?");
            $stmtUpdate->execute([$usosReales, $token_id]);
        }

        return $this->jsonResponse($response, [
            'folio'         => $folio,
            'nivel_general' => $nivel_general,
            'scores'        => $scores
        ], [
            'status' => 201,
            'meta'   => ['ok' => true, 'message' => 'Evaluación calificada y guardada según NOM-035']
        ]);
    }

    public function listar(Request $request, Response $response): Response {
        $queryParams = $request->getQueryParams();
        
        $empresa_id      = $queryParams['empresa_id'] ?? null;
        $planta_id       = $queryParams['planta_id'] ?? null;
        $departamento_id = $queryParams['departamento_id'] ?? null;
        $puesto_id       = $queryParams['puesto_id'] ?? null;
        $nivel           = $queryParams['nivel_general'] ?? null;

        $sql = "SELECT 
                e.id, 
                e.folio, 
                e.empresa_id, 
                e.planta_id, 
                e.departamento_id, 
                e.puesto_id, 
                e.nombre_colaborador,
                e.score_total, 
                e.nivel_general, 
                e.created_at,
                d.nombre AS departamento,
                p.nombre AS puesto
            FROM evaluaciones e
            LEFT JOIN departamentos d ON e.departamento_id = d.id
            LEFT JOIN puestos p ON e.puesto_id = p.id
            WHERE 1=1";
            
        $params = [];

        if ($empresa_id)      { $sql .= " AND e.empresa_id = ?"; $params[] = $empresa_id; }
        if ($planta_id)       { $sql .= " AND e.planta_id = ?"; $params[] = $planta_id; }
        if ($departamento_id) { $sql .= " AND e.departamento_id = ?"; $params[] = $departamento_id; }
        if ($puesto_id)       { $sql .= " AND e.puesto_id = ?"; $params[] = $puesto_id; }
        if ($nivel)           { $sql .= " AND e.nivel_general = ?"; $params[] = $nivel; }

        $db = Database::getConnection();
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $evaluaciones = $stmt->fetchAll();

        return $this->jsonResponse($response, [
            "data"      => $evaluaciones,
            "total"     => count($evaluaciones),
            "page"      => 1,
            "per_page"  => count($evaluaciones),
            "last_page" => 1
        ]);
    }

    public function detalle(Request $request, Response $response, array $args): Response {
        $param = $args['folio'];
        $db = Database::getConnection();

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
        ");
        $stmt->execute([$param, $param]);
        $eval = $stmt->fetch();

        if (!$eval) {
            return $this->jsonResponse($response, null, [
                'status' => 404,
                'meta' => ['ok' => false, 'message' => 'Evaluación no encontrada']
            ]);
        }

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

        // Lógica de dictamen si aplica en tu backend
        if (class_exists('\App\Services\EvaluacionService')) {
            $eval['dictamen_sugerido'] = \App\Services\EvaluacionService::obtenerDictamenSugerido(
                $eval['tipo_cuestionario'] ?? 'grande',
                $eval['nivel_general'] ?? 'Nulo'
            );
        }

        return $this->jsonResponse($response, ['data' => $eval]);
    }
}