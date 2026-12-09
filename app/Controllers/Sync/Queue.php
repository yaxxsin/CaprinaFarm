<?php

namespace App\Controllers\Sync;

use App\Controllers\CaprinaBaseController;

class Queue extends CaprinaBaseController
{
    public function index(): string
    {
        return $this->page('sync/queue', 'Antrian Sinkron', 'sync');
    }
}
