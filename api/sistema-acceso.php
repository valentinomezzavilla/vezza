<?php
declare(strict_types=1);

require __DIR__ . '/../admin/includes/bootstrap.php';

// Lo llaman los sistemas de los clientes (el botón "Pagar en el portal") con su token: POST /api/sistema-acceso → la url del portal.
sistema_api_run('acceso');
