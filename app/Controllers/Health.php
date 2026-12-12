<?php

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;

/** GET /health — for uptime monitors (NFR-02). Reports app + database status. */
class Health extends BaseController
{
    public function index(): ResponseInterface
    {
        $dbOk = true;

        try {
            db_connect()->query('SELECT 1');
        } catch (\Throwable) {
            $dbOk = false;
        }

        return $this->response->setStatusCode($dbOk ? 200 : 503)->setJSON([
            'status'   => $dbOk ? 'ok' : 'degraded',
            'app'      => 'ok',
            'database' => $dbOk ? 'ok' : 'down',
            'time'     => gmdate('c'),
        ]);
    }
}
