<?php
use Slim\Factory\AppFactory;
use Dotenv\Dotenv;

require __DIR__ . '/../vendor/autoload.php';

// Cargar variables de entorno
$dotenv = Dotenv::createImmutable(__DIR__ . '/..');
$dotenv->safeLoad();

$app = AppFactory::create();

// Parsear JSON en Request Body automáticamente
$app->addBodyParsingMiddleware();

// Routing Middleware
$app->addRoutingMiddleware();

// Error Middleware
$app->addErrorMiddleware(true, true, true);

// Cargar Middleware Global CORS
$cors = require __DIR__ . '/../src/Middleware/CorsMiddleware.php';
$cors($app);

// Cargar Rutas
$routes = require __DIR__ . '/../src/Routes/routes.php';
$routes($app);

$app->run();