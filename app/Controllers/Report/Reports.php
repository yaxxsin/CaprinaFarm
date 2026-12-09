<?php

namespace App\Controllers\Report;

use App\Controllers\CaprinaBaseController;

class Reports extends CaprinaBaseController
{
    public function index(): string
    {
        return $this->page('report/reports', 'Laporan', 'report');
    }
}
