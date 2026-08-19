<?php
namespace App\Routes;

use Slim\App;
use Slim\Routing\RouteCollectorProxy;
use App\Middleware\AuthMiddleware;
use App\Controllers\AuthController;
use App\Controllers\TokenController;
use App\Controllers\EmpresaController;
use App\Controllers\CatalogoController;
use App\Controllers\EvaluacionController;
use App\Controllers\FaseController;

return function (App $app) {
    
    // Grupo raíz de la API
    $app->group('/api', function (RouteCollectorProxy $group) {
        
        // =========================================================================
        // 🔓 ZONA PÚBLICA (Accesible por Colaboradores y Pantalla de Login externo)
        // =========================================================================
        
        // Autenticación de Administradores (Petición inicial pública)
        $group->post('/auth/login', [AuthController::class, 'login']);
        
        // Validación y Uso de Tokens (Flujo del empleado respondiendo test)
        $group->post('/token/validar', [TokenController::class, 'validar']);
        $group->put('/token/{codigo}/uso', [TokenController::class, 'incrementarUso']);

        // Guardar evaluación final (Acción pública del colaborador)
        $group->post('/evaluaciones', [EvaluacionController::class, 'guardar']);

        // LECTURA DE CATÁLOGOS ABIERTOS:
        // Se extraen del grupo protegido para alimentar InfoView sin lanzar error "Token no proporcionado"
        $group->get('/empresas/{id}/plantas', [CatalogoController::class, 'listarPlantas']);
        $group->get('/empresas/{id}/departamentos', [CatalogoController::class, 'listarDepartamentos']);
        $group->get('/departamentos/{id}/puestos', [CatalogoController::class, 'listarPuestos']);


        // =========================================================================
        // 🛡️ ZONA PRIVADA (Protegida por AuthMiddleware - Solo Administradores JWT)
        // =========================================================================
        $group->group('', function (RouteCollectorProxy $protected) {
            
            // Perfil del administrador logueado
            $protected->get('/auth/me', [AuthController::class, 'me']);

            // 🏢 CRUD Empresas
            $protected->get('/empresas', [EmpresaController::class, 'listar']);
            $protected->post('/empresas', [EmpresaController::class, 'crear']);
            $protected->get('/empresas/{id}', [EmpresaController::class, 'detalle']);
            $protected->put('/empresas/{id}', [EmpresaController::class, 'editar']);
            $protected->delete('/empresas/{id}', [EmpresaController::class, 'desactivar']);

            // 📑 Gestión e Inserción en Catálogos (Solo Admin añade sedes/áreas/puestos)
            $protected->post('/empresas/{id}/plantas', [CatalogoController::class, 'crearPlanta']);
            $protected->delete('/plantas/{id}', [CatalogoController::class, 'eliminarPlanta']);
            $protected->post('/empresas/{id}/departamentos', [CatalogoController::class, 'crearDepartamento']);
            $protected->delete('/departamentos/{id}', [CatalogoController::class, 'eliminarDepartamento']);
            $protected->post('/departamentos/{id}/puestos', [CatalogoController::class, 'crearPuesto']);
            $protected->delete('/puestos/{id}', [CatalogoController::class, 'eliminarPuesto']);

            // 🎫 Panel de Control de Tokens por Empresa
            $protected->get('/empresas/{id}/tokens', [TokenController::class, 'listarPorEmpresa']);
            $protected->post('/empresas/{id}/tokens', [TokenController::class, 'crear']);
            $protected->delete('/tokens/{id}', [TokenController::class, 'eliminar']);

            // 📝 Monitoreo de Evaluaciones (Reportes del Administrador)
            $protected->get('/evaluaciones', [EvaluacionController::class, 'listar']);
            $protected->get('/evaluaciones/{folio}', [EvaluacionController::class, 'detalle']);

            $protected->post('/fases/crear', [FaseController::class, 'crearFase']);
            $protected->post('/fases/corte', [FaseController::class, 'realizarCorteFase']);

            // 🛡️ Dentro del bloque $protected->group('', function (...) { ... })

            // Eliminar componentes de los sub-catálogos

        })->add(new AuthMiddleware()); // Se aplica el candado JWT estrictamente a este bloque

    });
};