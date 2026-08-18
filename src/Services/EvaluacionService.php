<?php

namespace App\Services;

use App\Database;

class EvaluacionService {

    /**
     * Determina la sugerencia de actuación y dictamen según el resultado y las guías de la NOM-035
     */
    public static function obtenerDictamenSugerido(string $tipoGuia, string $nivelGeneral, bool $requiereAtencionClinicaGuiaI = false): array {
        // Prioridad 1: Guía I (Acontecimientos Traumáticos Severos)
        if ($tipoGuia === 'guia_I' || $requiereAtencionClinicaGuiaI) {
            return [
                'requiere_canalizacion' => true,
                'nivel_urgencia'        => 'critico',
                'dictamen'              => 'Atención Médica/Psicológica Inmediata Requerida (Guía I - ATS)',
                'sugerencias'           => [
                    'Canalizar inmediatamente al colaborador a la Unidad Médica, Servicio Médico de la empresa o institución de salud (IMSS/ISSSTE/Psicólogo).',
                    'Documentar el formato de remisión/canalización clínica en la carpeta de evidencias.',
                    'Dar seguimiento confidencial al estado de salud del trabajador.'
                ]
            ];
        }

        // Prioridad 2: Guías II y III según el Nivel de Riesgo Global (Tabla A.1 STPS)
        switch ($nivelGeneral) {
            case 'Muy Alto':
                return [
                    'requiere_canalizacion' => true,
                    'nivel_urgencia'        => 'critico',
                    'dictamen'              => 'Se requiere realizar un análisis de cada dominio y canalización médica/psicológica.',
                    'sugerencias'           => [
                        'Se sugiere canalizar inmediatamente al colaborador a examen médico o evaluación psicológica clínica.',
                        'Realizar un análisis de cada uno de los dominios para identificar factores de riesgo específicos.',
                        'Formular e implementar un programa de intervención específico para el centro de trabajo o área afectada.'
                    ]
                ];

            case 'Alto':
                return [
                    'requiere_canalizacion' => false,
                    'nivel_urgencia'        => 'advertencia',
                    'dictamen'              => 'Se requiere análisis focalizado e intervención en el área afectada.',
                    'sugerencias'           => [
                        'Realizar un análisis de los dominios en nivel Alto o Muy Alto.',
                        'Evaluar la conveniencia de canalizar a valoración clínica si el colaborador manifiesta alteraciones en la salud.',
                        'Implementar un programa de intervención y revisión de la carga/jornada de trabajo.'
                    ]
                ];

            case 'Medio':
                return [
                    'requiere_canalizacion' => false,
                    'nivel_urgencia'        => 'advertencia',
                    'dictamen'              => 'Se requiere revisión y sensibilización en las políticas del centro de trabajo.',
                    'sugerencias'           => [
                        'Revisar las políticas de prevención de riesgos psicosociales y la promoción del entorno organizacional favorable.',
                        'Aplicar acciones de sensibilización, talleres de gestión del estrés y comunicación organizativa.',
                        'Reforzar los mecanismos de buzón de quejas o denuncias por violencia laboral.'
                    ]
                ];

            case 'Bajo':
                return [
                    'requiere_canalizacion' => false,
                    'nivel_urgencia'        => 'informativo',
                    'dictamen'              => 'Se requiere mayor difusión de las políticas de prevención.',
                    'sugerencias'           => [
                        'Promover y difundir la política de prevención de riesgos psicosociales.',
                        'Realizar campañas de integración y difusión de programas de salud en el trabajo.'
                    ]
                ];

            case 'Nulo':
            default:
                return [
                    'requiere_canalizacion' => false,
                    'nivel_urgencia'        => 'informativo',
                    'dictamen'              => 'Riesgo Despreciable. No se requieren acciones adicionales obligatorias.',
                    'sugerencias'           => [
                        'Mantener el seguimiento y la prevención continua conforme a la norma.'
                    ]
                ];
        }
    }

    /**
     * Método para obtener el detalle de una evaluación adjuntando su dictamen
     */
    public static function obtenerDetalleEvaluacion($evaluacionId) {
        $db = Database::getConnection();
        
        $stmt = $db->prepare("SELECT e.*, d.nombre AS departamento, p.nombre AS puesto 
                              FROM evaluaciones e 
                              LEFT JOIN departamentos d ON e.departamento_id = d.id 
                              LEFT JOIN puestos p ON e.puesto_id = p.id 
                              WHERE e.id = ? OR e.folio = ?");
        $stmt->execute([$evaluacionId, $evaluacionId]);
        $evaluacion = $stmt->fetch();

        if (!$evaluacion) {
            return null;
        }

        // Generamos el dictamen dinámico usando la lógica del Service
        $evaluacion['dictamen_sugerido'] = self::obtenerDictamenSugerido(
            $evaluacion['tipo_guia'] ?? 'guia_II',
            $evaluacion['nivel_general'] ?? 'Nulo',
            (bool)($evaluacion['requiere_atencion_guia_1'] ?? false)
        );

        return $evaluacion;
    }
}