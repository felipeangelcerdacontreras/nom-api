<?php
namespace App\Controllers;

use Psr\Http\Message\ResponseInterface as Response;

class BaseController {
    /**
     * Respuesta JSON unificada compatible con Intelephense.
     *
     * @param Response $response Objeto Response PSR-7.
     * @param mixed $data Datos principales (se envuelven en 'data').
     * @param array $options Configuración opcional ['status' => 200, 'meta' => [...]]
     */
    protected function jsonResponse(Response $response, $data = null, array $options = []): Response {
        $status = isset($options['status']) ? (int)$options['status'] : 200;
        $payload = [];

        // 1. Inyectar metadatos complementarios en la raíz si existen
        if (isset($options['meta']) && is_array($options['meta'])) {
            $payload = $options['meta'];
        }

        // 2. Procesar y encapsular los datos principales
        if ($data !== null) {
            if (is_array($data) && isset($data['data'])) {
                $payload = array_merge($payload, $data);
            } else {
                $payload['data'] = $data;
            }
        }

        $response->getBody()->write(json_encode($payload));
        return $response->withHeader('Content-Type', 'application/json')->withStatus($status);
    }
}